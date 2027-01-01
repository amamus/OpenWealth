<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;

/**
 * Front controller pipeline integration tests (M2 Task 1, slice 1C).
 *
 * Drives the real composition root (src/bootstrap.php) through isolated PHP
 * subprocesses (Fixtures/pipeline_harness.php) with temporary session and
 * workload storage, proving pipeline ordering: session before CSRF, security
 * headers around every response (including rejections), early rejection
 * before controller work, localized route/error text in both locales, and
 * safe production errors.
 */
final class FrontControllerPipelineTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testFrontControllerPipelineStartsSessionBeforeCsrf(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);

            // 1. State-changing request without a CSRF token: rejected with
            // 403 (not 500) — proof that the session was already active when
            // CSRF ran — and the session file exists, while the controller
            // spy was never invoked.
            $post = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy'),
            ]);
            $this->assertNull($post['threw'], 'pipeline must not throw: ' . json_encode($post['threw']));
            $this->assertSame([], $post['missing']);
            $this->assertSame(403, $post['status']);
            $this->assertSame('csrf.token_missing', $this->errorCode($post['body']));
            $this->assertSame(0, $post['spy_calls'], 'CSRF rejection must happen before the controller');
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: [], 'session must be initialised before CSRF');
            $this->assertSecurityHeaders($post['headers']);

            // 2. Safe request: home route renders localized text with
            // security headers and no-store.
            $get = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/'),
            ]);
            $this->assertNull($get['threw']);
            $this->assertSame(200, $get['status']);
            $this->assertTrue(str_contains($get['body'], 'Willkommen bei OpenWealth'), 'German home text must be rendered: ' . $get['body']);
            $this->assertSecurityHeaders($get['headers']);

            // 3. Token flow across admitted request contexts sharing one
            // cookie jar. The form controller issues the token in request
            // scope; logout validates it, destroys the file, and reuse of the
            // destroyed jar fails closed. No token or session ID is emitted.
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $override,
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    ['method' => 'POST', 'path' => '/logout', 'session_id' => '@A', 'use_token' => 'A', 'token_target' => 'header'],
                    ['method' => 'POST', 'path' => '/logout', 'session_id' => '@A', 'use_token' => 'A', 'token_target' => 'header'],
                ],
            ]);
            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(3, $flow['workflow']);
            [$form, $logout, $reuse] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertTrue($form['csrf']['bound'] ?? false);
            $this->assertTrue($form['jar_files']['A'] ?? false, 'admitted form request creates the native session file');
            $this->assertSame(200, $logout['status'], 'valid CSRF token must reach the logout controller');
            $this->assertTrue(str_contains($logout['body'], 'Sitzungsdaten wurden gelöscht'), 'logout confirmation must be rendered');
            $this->assertFalse($logout['jar_files']['A'] ?? true, 'logout must destroy the server-side session file');
            $this->assertSame(403, $reuse['status']);
            $this->assertSame('csrf.token_invalid', $this->errorCode($reuse['body']));
            $this->assertFalse($reuse['jar_files']['A'] ?? true, 'the destroyed jar stays destroyed');
            $this->assertTrue($reuse['session_id_changed'] ?? false, 'strict mode issues a fresh id for the destroyed jar');

            // 4. Logout without a token is rejected and destroys nothing.
            $freshDir = $this->tempDir();
            $freshOverride = $this->override($freshDir, $this->tempDir());
            $noToken = $this->runHarness([
                'mode' => 'kernel',
                'config_override' => $freshOverride,
                'server' => $this->server('POST', '/logout'),
            ]);
            $this->assertSame(403, $noToken['status']);
            $this->assertCount(1, glob($freshDir . '/sess_*') ?: [], 'rejected logout must not destroy the session');

            // 5. Unknown route: localized 404 with security headers.
            $notFound = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/nope'),
            ]);
            $this->assertSame(404, $notFound['status']);
            $this->assertTrue(str_contains($notFound['body'], 'Seite nicht gefunden'));
            $this->assertSecurityHeaders($notFound['headers']);

            // 6. Both locales: English route and error text.
            $enOverride = array_replace_recursive($override, ['app' => ['default_locale' => 'en-GB']]);
            $enHome = $this->runHarness(['mode' => 'run', 'config_override' => $enOverride, 'server' => $this->server('GET', '/')]);
            $this->assertSame(200, $enHome['status']);
            $this->assertTrue(str_contains($enHome['body'], 'Welcome to OpenWealth'), 'English home text must be rendered');
            $enNotFound = $this->runHarness(['mode' => 'run', 'config_override' => $enOverride, 'server' => $this->server('GET', '/nope')]);
            $this->assertSame(404, $enNotFound['status']);
            $this->assertTrue(str_contains($enNotFound['body'], 'Page not found'), 'English 404 text must be rendered');

            // 7. Oversized body: 413 before the controller, with headers.
            $oversized = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy'),
                'raw_body' => str_repeat('a', 70000),
            ]);
            $this->assertSame(413, $oversized['status']);
            $this->assertSame('http.body_too_large', $this->errorCode($oversized['body']));
            $this->assertSame(0, $oversized['spy_calls'], 'oversized body must be rejected before the controller');
            $this->assertSecurityHeaders($oversized['headers']);

            // 8. JSON handling at the front controller: excessive nesting is
            // 413 (both via the middleware depth check and via the decoder
            // cap), malformed JSON is 422 — all with security headers.
            $deepJson = str_repeat('{"n":', 100) . '1' . str_repeat('}', 100);
            $deep = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => $deepJson,
                'spy_route' => true,
            ]);
            $this->assertSame(413, $deep['status']);
            $this->assertSame('http.json_depth_exceeded', $this->errorCode($deep['body']));
            $this->assertSame(0, $deep['spy_calls']);
            $this->assertSecurityHeaders($deep['headers']);

            $veryDeepJson = str_repeat('{"n":', 600) . '1' . str_repeat('}', 600);
            $veryDeep = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => $veryDeepJson,
            ]);
            $this->assertSame(413, $veryDeep['status']);
            $this->assertSame('http.json_depth_exceeded', $this->errorCode($veryDeep['body']));
            $this->assertSecurityHeaders($veryDeep['headers']);

            $malformed = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => '{"broken": ',
            ]);
            $this->assertSame(422, $malformed['status']);
            $this->assertSame('http.invalid_json', $this->errorCode($malformed['body']));
            $this->assertSecurityHeaders($malformed['headers']);

            $shallow = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('GET', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => '{"a":1}',
            ]);
            $this->assertSame(200, $shallow['status']);
            $this->assertSame('spy-ok', $shallow['body']);
            $this->assertSame(1, $shallow['spy_calls']);

            // 9. HTTPS enforcement: insecure requests are redirected to the
            // configured canonical host before any controller work.
            $insecureServer = $this->server('GET', '/spy');
            unset($insecureServer['HTTPS']);
            $insecure = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $insecureServer,
            ]);
            $this->assertSame(308, $insecure['status']);
            $this->assertSame('https://localhost/spy', $insecure['headers']['Location'] ?? null);
            $this->assertSame(0, $insecure['spy_calls'], 'HTTPS redirect must happen before the controller');
            $this->assertSecurityHeaders($insecure['headers']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLogoutDestroyFailureIsContainedAndDoesNotEraseSessionState(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $this->tempDir());
            $marker = 'LOGOUT-DESTROY-FAULT-MARKER';
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $override,
                'workflow' => [
                    [
                        'method' => 'GET',
                        'path' => '/csrf-form',
                        'jar_ref' => 'A',
                        'token_ref' => 'A',
                        'session_marker' => $marker,
                    ],
                    [
                        'method' => 'POST',
                        'path' => '/logout',
                        'session_id' => '@A',
                        'use_token' => 'A',
                        'token_target' => 'header',
                        'fault' => 'rollback_destroy',
                        'expected_marker' => $marker,
                    ],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(2, $flow['workflow']);
            [$form, $logout] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(503, $logout['status'], 'failed native destruction must never render logout success');
            $this->assertSame('session.logout_failed', $this->errorCode($logout['body']));
            $this->assertTrue(str_contains($logout['body'], 'Abmeldung konnte nicht sicher abgeschlossen werden'));
            $this->assertFalse(str_contains($logout['body'], 'Sitzungsdaten wurden gelöscht'));
            $headers = $logout['headers'];
            $this->assertSame('FAILED', $headers['X-Session-Cleanup-Status'] ?? null);
            $this->assertSame('POST_START', $headers['X-Session-Failure-Phase'] ?? null);
            $this->assertSame('io_destroy', $headers['X-Session-Cleanup-Reason'] ?? null);
            $this->assertSame('UNKNOWN', $headers['X-Session-Rollback-Status'] ?? null);
            $this->assertSame('RESUMED', $headers['X-Session-Rollback-Classification'] ?? null);
            $this->assertSame('io_destroy', $headers['X-Session-Rollback-Reason'] ?? null);
            $this->assertSame('UNKNOWN', $headers['X-Session-Logout-Status'] ?? null);
            $this->assertTrue($logout['jar_files']['A'] ?? false, 'the injected destroy returned false without deleting the file');
            $this->assertTrue($logout['marker_preserved'] ?? false, 'automatic teardown must not write cleared request data after failed destruction');
            $events = $logout['session_events'] ?? [];
            $this->assertSame(1, count(array_keys($events, 'session_destroy', true)));
            $this->assertSecurityHeaders($headers);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testConsumedMultipartLogoutIsRejectedEvenWithValidCsrf(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $this->tempDir());
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $override,
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    [
                        'method' => 'POST',
                        'path' => '/logout',
                        'session_id' => '@A',
                        'use_token' => 'A',
                        'token_target' => 'header',
                        'server' => [
                            'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                            'CONTENT_LENGTH' => '50',
                        ],
                        'post' => ['payload' => 'small'],
                    ],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(2, $flow['workflow']);
            [$form, $logout] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(413, $logout['status']);
            $this->assertSame('http.body_too_large', $this->errorCode($logout['body']));
            $this->assertSame('raw_body_unavailable', $logout['headers']['X-Request-Body-Rejection'] ?? null);
            $this->assertFalse(str_contains($logout['body'], 'Sitzungsdaten wurden gelöscht'));
            $this->assertTrue($logout['jar_files']['A'] ?? false, 'request-limit rejection must happen before the logout controller');
            $this->assertSecurityHeaders($logout['headers']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCompositionFailuresAreContainedByASafeOuterBoundary(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $missingStorage = $sessionStorage . '/does-not-exist';
            $override = $this->override($missingStorage, $this->tempDir());

            // Session initialisation fails during composition (before any
            // kernel exists): the outer boundary must return a safe, decorated
            // 500 instead of leaking the exception to the SAPI.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/'),
            ]);
            $this->assertNull($out['threw'], 'the outer boundary must contain composition failures: ' . json_encode($out['threw']));
            $this->assertSame(500, $out['status']);
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(str_contains($out['body'], 'Die Anfrage konnte nicht verarbeitet werden'), 'localized safe error text must be rendered');
            $this->assertFalse(str_contains($out['body'], $missingStorage), 'the failing path must not be disclosed');
            $this->assertFalse(str_contains($out['body'], 'RuntimeException'), 'exception class must not be disclosed');
            $this->assertFalse(str_contains($out['body'], 'Stack trace'), 'no stack trace may be disclosed');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 5) — extends the nonexistent-root controller
     * probe into a regression test: the LAST-RESORT safe boundary (no config,
     * no dictionary, no template — the project root does not exist) must
     * still carry the COMPLETE mandatory header set with fixed safe values,
     * including HSTS on secure requests, and must disclose nothing.
     */
    public function testLastResortFallbackCarriesTheCompleteMandatoryHeaderSet(): void
    {
        try {
            $missingRoot = $this->tempDir() . '/does-not-exist';

            // Secure request: the complete set including HSTS.
            $out = $this->runHarness([
                'mode' => 'run',
                'project_root' => $missingRoot,
                'server' => $this->server('GET', '/'),
            ]);
            $this->assertNull($out['threw'], 'the last-resort boundary must contain total composition failure: ' . json_encode($out['threw']));
            $this->assertSame(500, $out['status']);
            $headers = $out['headers'];
            $this->assertSame("default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'", $headers['Content-Security-Policy'] ?? null, 'fixed safe CSP must be present even with no configuration');
            $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null, 'Referrer-Policy must be present');
            $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
            $this->assertSame('DENY', $headers['X-Frame-Options'] ?? null, 'frame protection must be present');
            $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
            $this->assertSame('max-age=31536000', $headers['Strict-Transport-Security'] ?? null, 'HSTS must be present on secure requests');
            $this->assertSame('', $out['body'], 'the last-resort body must disclose nothing');
            $this->assertFalse(str_contains((string)json_encode($headers), $missingRoot), 'no path may be disclosed in headers');

            // Insecure request: the same fixed set, but no HSTS.
            $out2 = $this->runHarness([
                'mode' => 'run',
                'project_root' => $missingRoot,
                'server' => $this->server('GET', '/', ['HTTPS' => 'off']),
            ]);
            $this->assertNull($out2['threw'], 'insecure last-resort run must not throw: ' . json_encode($out2['threw']));
            $this->assertSame(500, $out2['status']);
            $headers2 = $out2['headers'];
            $this->assertSame("default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'", $headers2['Content-Security-Policy'] ?? null);
            $this->assertSame('no-referrer', $headers2['Referrer-Policy'] ?? null);
            $this->assertSame('nosniff', $headers2['X-Content-Type-Options'] ?? null);
            $this->assertSame('DENY', $headers2['X-Frame-Options'] ?? null);
            $this->assertSame('no-store', $headers2['Cache-Control'] ?? null);
            $this->assertFalse(isset($headers2['Strict-Transport-Security']), 'HSTS must not be emitted on insecure requests');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPipelineExceptionsReturnDecoratedSafeErrors(): void
    {
        try {
            $override = $this->override($this->tempDir(), $this->tempDir());
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'boom_route' => true,
                'server' => $this->server('GET', '/boom'),
            ]);
            $this->assertNull($out['threw'], 'the kernel boundary must contain pipeline exceptions: ' . json_encode($out['threw']));
            $this->assertSame(500, $out['status']);
            // The exception unwound past the headers middleware: the error
            // response must still carry every mandatory header.
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(str_contains($out['body'], 'Die Anfrage konnte nicht verarbeitet werden'));
            foreach (['hunter2', '/secret/internal/path', 'SQL', 'RuntimeException', 'boom'] as $forbidden) {
                $this->assertFalse(str_contains($out['body'], $forbidden), "error page must not disclose '{$forbidden}'");
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testOversizedMalformedJsonIsRejectedBySizeBeforeParsing(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $this->tempDir());
            // Controller probe case from review round 1: an oversized malformed
            // JSON body must be 413 (size first), never 422. Shallow garbage
            // ('x' repeated) is a pure syntax error at depth 1 — unlike
            // repeated '{"broken": ' which nests deeply and hits the depth cap.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => str_repeat('x', 60000), // 60,000 bytes < 65,536
            ]);
            // 60,000 bytes is UNDER the 65,536 limit: parsing happens and fails.
            $this->assertSame(422, $out['status']);
            $this->assertSame('http.invalid_json', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
            // Critical 1: the rejection must flow through the whole ordered
            // pipeline — the session is initialised before the request-limit
            // stage rejects (previously JSON errors returned before any
            // session, workload counters or routing existed).
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: [], 'JSON rejection must happen inside the pipeline, after session initialisation');

            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => str_repeat('x', 72000), // 72,000 bytes > 65,536
            ]);
            $this->assertSame(413, $out['status'], 'oversize must be rejected before JSON parsing');
            $this->assertSame('http.body_too_large', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(count(glob($sessionStorage . '/sess_*') ?: []) >= 1, 'oversize rejection must also flow through the pipeline');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testJsonBodyIsDecodedInTheOrderedRequestLimitStage(): void
    {
        // Immediate-pass characterization: the decoded-body contract held
        // before fix round 1 as well (decoding happened early in run()); this
        // test pins that the contract still holds now that decoding moved into
        // the ordered request-limit stage inside the pipeline.
        try {
            $override = $this->override($this->tempDir(), $this->tempDir());
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'spy_echo_body' => true,
                'server' => $this->server('GET', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => '{"a":{"b":1}}',
            ]);
            $this->assertNull($out['threw']);
            $this->assertSame(200, $out['status']);
            $this->assertSame('{"a":{"b":1}}', $out['body'], 'the decoded JSON body must reach the controller');
            $this->assertSame(1, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testHttpsRedirectPreservesTheQueryString(): void
    {
        try {
            $override = $this->override($this->tempDir(), $this->tempDir());
            $insecureServer = $this->server('GET', '/spy?x=1&lang=de');
            unset($insecureServer['HTTPS']);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $insecureServer,
            ]);
            $this->assertSame(308, $out['status']);
            $this->assertSame('https://localhost/spy?x=1&lang=de', $out['headers']['Location'] ?? null, 'redirect must preserve the query string (Minor 2, declared fix)');
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testProductionWithoutHashKeyFailsClosedAtComposition(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            // Deliberately NO workload.client_hash_key override and production
            // environment (the committed default): composition must fail
            // closed and the outer boundary must contain it (Important 3+6).
            $override = [
                'session' => ['storage_path' => $sessionStorage],
                'workload' => ['storage_path' => $workloadStorage],
            ];
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'server' => $this->server('GET', '/'),
            ]);
            $this->assertNull($out['threw'], 'the outer boundary must contain the missing-key failure: ' . json_encode($out['threw']));
            $this->assertSame(500, $out['status'], 'production without a contract-format hash key must not serve requests');
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(str_contains($out['body'], 'Die Anfrage konnte nicht verarbeitet werden'));
            $this->assertFalse(str_contains($out['body'], 'hash'), 'no key material or internals may be disclosed');
            $this->assertFalse(str_contains($out['body'], 'RuntimeException'));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 1 (Important 8): client-facing rejections carry the localized
     * equivalent message from the external dictionaries (wired at composition)
     * alongside the stable technical code — German by default, English with an
     * en-GB override.
     */
    /**
     * Fix round 3 (Risk B) — routes registered WITHOUT metadata default to
     * the distinct UNCLASSIFIED state, and the production validation hook
     * rejects them on EVERY method before the controller with zero controller
     * calls. Omitted metadata must never silently disable work validation
     * (the Task 4/7/8 integration boundary is fail-closed).
     */
    public function testOmittedRouteMetadataIsRejectedBeforeControllerOnEveryMethod(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);

            foreach (['GET', 'POST'] as $method) {
                $out = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'unclassified_route' => true,
                    'server' => $this->server($method, '/unclassified'),
                    'post' => $method === 'POST' ? ['scenarios' => [['term_months' => 12]]] : [],
                ]);
                $this->assertNull($out['threw'], "{$method} /unclassified must not throw: " . json_encode($out['threw']));
                $this->assertSame(422, $out['status'], "{$method} on an unclassified route must be rejected");
                $this->assertSame('workload.unclassified_route', $this->errorCode($out['body']));
                $this->assertSame(0, $out['spy_calls'], "{$method} unclassified rejection must make zero controller calls");
                $this->assertSecurityHeaders($out['headers']);
                $this->assertTrue(
                    str_contains($out['body'], 'Die Anfrage') || str_contains($out['body'], 'unclassified'),
                    'the rejection must carry external dictionary text, not a raw key: ' . $out['body']
                );
                // Admission is still consumed exactly once before the rejection.
                $this->assertTrue(is_file($workloadStorage . '/global.count'), 'admission must be consumed before the unclassified rejection');
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testErrorResponsesCarryLocalizedMessages(): void
    {
        try {
            $override = $this->override($this->tempDir(), $this->tempDir());

            // 403 CSRF rejection, default locale (de-DE).
            $post = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy'),
            ]);
            $this->assertSame(403, $post['status']);
            $decoded = json_decode($post['body'], true);
            $this->assertSame('csrf.token_missing', $decoded['error']['code'] ?? null, 'the technical code must stay stable');
            $this->assertTrue(is_string($decoded['error']['message'] ?? null) && $decoded['error']['message'] !== '', 'the rejection must carry a localized message');
            $this->assertTrue(str_contains((string)$decoded['error']['message'], 'Sitzungstoken'), 'default locale must render German: ' . $post['body']);

            // 413 request-limit rejection, default locale.
            $oversized = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy'),
                'raw_body' => str_repeat('a', 70000),
            ]);
            $this->assertSame(413, $oversized['status']);
            $decoded = json_decode($oversized['body'], true);
            $this->assertSame('http.body_too_large', $decoded['error']['code'] ?? null);
            $this->assertTrue(is_string($decoded['error']['message'] ?? null) && $decoded['error']['message'] !== '');

            // English override: equivalent en-GB rendering, same stable codes.
            $enOverride = array_replace_recursive($override, ['app' => ['default_locale' => 'en-GB']]);
            $enPost = $this->runHarness([
                'mode' => 'run',
                'config_override' => $enOverride,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy'),
            ]);
            $this->assertSame(403, $enPost['status']);
            $decoded = json_decode($enPost['body'], true);
            $this->assertSame('csrf.token_missing', $decoded['error']['code'] ?? null, 'codes must be locale-independent');
            $this->assertTrue(str_contains((string)($decoded['error']['message'] ?? ''), 'session token'), 'en-GB override must render English: ' . $enPost['body']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 1, ADR-0011): EVERY request consumes exactly one
     * client/global admission BEFORE any rejection. Repeated oversize
     * rejections must eventually produce 429 with Retry-After (admission
     * rejects before the request-limit stage), capacity stays 503, counter
     * state proves exactly one consume per request (no double counting), and
     * every early rejection still makes zero controller calls with mandatory
     * security headers on every response.
     */
    public function testEveryEarlyRejectionConsumesExactlyOneAdmissionBeforeAnyRejection(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['workload']['client_limit'] = 3; // small limit so repetition reaches 429

            $oversize = fn(): array => [
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/spy', ['CONTENT_TYPE' => 'application/json']),
                'raw_body' => str_repeat('x', 70000),
            ];

            // Requests 1-3: admission allows, the request-limit stage rejects
            // with 413 — but the admission was already consumed.
            for ($i = 1; $i <= 3; $i++) {
                $out = $this->runHarness($oversize());
                $this->assertNull($out['threw']);
                $this->assertSame(413, $out['status'], "request {$i} must be 413 (admission allowed, size rejects)");
                $this->assertSame('http.body_too_large', $this->errorCode($out['body']));
                $this->assertSame(0, $out['spy_calls'], 'early rejection must make zero controller calls');
                $this->assertSecurityHeaders($out['headers']);
            }

            // Counter state after the three 413s proves each early rejection
            // consumed exactly one admission (pre-fix round 2 these requests
            // bypassed the counters entirely and no counter files existed).
            $global = json_decode((string)file_get_contents($workloadStorage . '/global.count'), true);
            $this->assertSame(3, $global['count'] ?? null, 'each 413 rejection must consume exactly one admission');

            // Request 4: the admission itself rejects with 429 + Retry-After
            // BEFORE the request-limit stage (which would say 413).
            $out = $this->runHarness($oversize());
            $this->assertNull($out['threw']);
            $this->assertSame(429, $out['status'], 'repeated early rejections must eventually produce 429');
            $this->assertSame('workload.rate_exceeded', $this->errorCode($out['body']));
            $retryAfter = $out['headers']['Retry-After'] ?? null;
            $this->assertTrue(is_string($retryAfter) && ctype_digit($retryAfter) && (int)$retryAfter >= 1, '429 must carry Retry-After');
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);

            // Counter state proves no double counting and no bypass: the three
            // allowed admissions incremented exactly once each; the denied
            // fourth consume made the 429 decision without incrementing (the
            // store's pinned semantics: a rejected consume never burns
            // budget). The 429 status itself proves the fourth request reached
            // admission instead of bypassing it.
            $global = json_decode((string)file_get_contents($workloadStorage . '/global.count'), true);
            $this->assertSame(3, $global['count'] ?? null, 'no double counting: three allowed admissions, one denied decision');
            $buckets = glob($workloadStorage . '/client_*.count') ?: [];
            $this->assertCount(1, $buckets, 'one client bucket for the single remote address');
            $client = json_decode((string)file_get_contents($buckets[0]), true);
            $this->assertSame(3, $client['count'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 3 (Risk A, ADR-0013): the every-request counter admission
     * runs BEFORE any session side effect. Requests rejected at admission
     * (429) must create NO session file and perform NO cleanup — the
     * controller probe reproduced requests where 429-rejected calls still
     * created session files because session_start() ran at composition time.
     */
    public function testAdmissionPrecedesAllSessionSideEffects(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['workload']['client_limit'] = 2;
            // Long window so the test cannot straddle a window boundary.
            $override['workload']['window_seconds'] = 3600;

            $job = fn(): array => [
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('GET', '/spy'),
            ];

            // Requests 1-2: admitted — each runs the bounded pre-session
            // cleanup and starts a session (one native file per cookieless
            // request).
            for ($i = 1; $i <= 2; $i++) {
                $out = $this->runHarness($job());
                $this->assertNull($out['threw']);
                $this->assertSame(200, $out['status'], "admitted request {$i} must reach the controller");
                $this->assertSame(1, $out['spy_calls']);
                $this->assertTrue($out['session_active'], "admitted request {$i} must start its session inside the pipeline");
            }
            $sessionFilesBefore = glob($sessionStorage . '/sess_*') ?: [];
            sort($sessionFilesBefore);
            $this->assertCount(2, $sessionFilesBefore, 'each admitted cookieless request starts exactly one session');

            // The coordination lock file is owner-only, empty and carries no
            // session IDs or planning data (ADR-0013).
            $lockFile = $sessionStorage . '/.cleanup.lock';
            $this->assertTrue(is_file($lockFile), 'the same-store coordination lock must exist inside the approved store');
            $this->assertSame(0600, fileperms($lockFile) & 0777, 'the coordination lock must be owner-only 0600');
            $this->assertSame(0, filesize($lockFile), 'the coordination lock must be empty (no session IDs, no planning data)');

            // Plant an expired session file BETWEEN requests: any cleanup
            // pass would remove it, so its survival proves no cleanup ran.
            $expired = $sessionStorage . '/sess_expiredprobe';
            file_put_contents($expired, 'expired');
            touch($expired, time() - 28800 - 3600);
            clearstatcache();
            $expectedFiles = $sessionFilesBefore;
            $expectedFiles[] = $expired;
            sort($expectedFiles);

            // Requests 3-5: the admission itself rejects with 429 — BEFORE
            // any session side effect. No new session file, no cleanup (the
            // planted expired file must survive), zero controller calls.
            for ($i = 3; $i <= 5; $i++) {
                $out = $this->runHarness($job());
                $this->assertNull($out['threw']);
                $this->assertSame(429, $out['status'], "post-limit request {$i} must be rejected at admission");
                $this->assertSame('workload.rate_exceeded', $this->errorCode($out['body']));
                $this->assertSame(0, $out['spy_calls'], 'admission rejection must make zero controller calls');
                $this->assertFalse($out['session_active'], "post-429 request {$i} must not start a session");
                $this->assertSecurityHeaders($out['headers']);
                $retryAfter = $out['headers']['Retry-After'] ?? null;
                $this->assertTrue(is_string($retryAfter) && (int)$retryAfter >= 1, '429 must carry Retry-After');
                $filesAfter = glob($sessionStorage . '/sess_*') ?: [];
                sort($filesAfter);
                $this->assertSame($expectedFiles, $filesAfter, "post-429 request {$i} must create NO session file and remove NONE (no cleanup)");
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix rounds 3–4 (ADR-0013/0014): when the shared end-to-end budget is
     * exhausted before proven END, the request is rejected with a contained,
     * localized 503
     * carrying the mandatory headers — BEFORE session_start, so no session
     * file is created and the controller never runs. Once the store fits the
     * budget again, the pipeline recovers.
     */
    public function testCleanupSaturationRejectsContainedBeforeSessionStart(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);
            // Default C = 166 fixed + 1×16 = 182. This store needs 166 fixed
            // + 42 cleanup = 208, so END is unreachable. After foreign-file
            // removal the lock-only store needs 178 and fits the same C.
            $override['session']['cleanup_batch'] = 1;
            for ($i = 0; $i < 10; $i++) {
                file_put_contents($sessionStorage . '/foreign_' . $i, 'x');
            }
            clearstatcache();

            $job = [
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('GET', '/spy'),
            ];
            $out = $this->runHarness($job);
            $this->assertNull($out['threw'], 'saturation must be a contained response, not an exception: ' . json_encode($out['threw']));
            $this->assertSame(503, $out['status'], 'budget exhaustion before proven END must be a contained 503');
            $this->assertSame('session.cleanup_saturated', $this->errorCode($out['body']));
            $decoded = json_decode($out['body'], true);
            $this->assertSame(
                'Die Sitzungsaufräumarbeit ist ausgelastet. Bitte versuchen Sie es später erneut.',
                is_array($decoded) ? ($decoded['error']['message'] ?? null) : null,
                'the localized de message must render from the external dictionary: ' . $out['body']
            );
            $this->assertSecurityHeaders($out['headers']);
            $this->assertSame(0, $out['spy_calls'], 'saturation must prevent any controller call');
            $this->assertFalse($out['session_active'], 'saturation must prevent session_start');
            $this->assertSame(0, $out['session_start_calls'], 'saturation must be detected before the native session_start spy');
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: [], 'saturation must create no session file');

            // Recovery: removing the foreign entries lets the same bounded
            // pass prove END — the next request starts its session and
            // reaches the controller.
            foreach (glob($sessionStorage . '/foreign_*') ?: [] as $file) {
                unlink($file);
            }
            clearstatcache();
            $out = $this->runHarness($job);
            $this->assertNull($out['threw']);
            $this->assertSame(200, $out['status'], 'once the store fits the budget the pipeline recovers');
            $this->assertSame(1, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls'], 'the recovered request crosses the native start boundary exactly once');
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: [], 'the recovered request starts its session');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 3 (Risk A coordination / ADR-0013): the cleanup→session_start
     * transition is serialized with a bounded nonblocking same-store
     * technical lock. When the lock cannot be acquired, the request is
     * SATURATED (contained 503) rather than running cleanup concurrently —
     * and recovers once the lock is free.
     */
    public function testCleanupLockContentionSaturates(): void
    {
        $lockHandle = null;
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);

            // Hold the same-store coordination lock from THIS process: the
            // harness subprocess must fail to acquire it (cross-process
            // flock conflict) and saturate instead of cleaning up
            // concurrently.
            $lockFile = $sessionStorage . '/.cleanup.lock';
            file_put_contents($lockFile, '');
            chmod($lockFile, 0600);
            $lockHandle = fopen($lockFile, 'r+');
            $this->assertTrue(is_resource($lockHandle));
            $this->assertTrue(flock($lockHandle, LOCK_EX | LOCK_NB), 'the test process must hold the coordination lock');

            $job = [
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('GET', '/spy'),
            ];
            $out = $this->runHarness($job);
            $this->assertNull($out['threw']);
            $this->assertSame(503, $out['status'], 'an unacquirable coordination lock must saturate, not run cleanup concurrently');
            $this->assertSame('session.cleanup_saturated', $this->errorCode($out['body']));
            $this->assertSecurityHeaders($out['headers']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame(0, $out['session_start_calls'], 'lock acquisition saturation must precede the native start spy');
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: [], 'lock saturation must prevent session_start');

            // Release: the next request acquires the lock, completes the
            // bounded pass and starts its session.
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
            $lockHandle = null;
            $out = $this->runHarness($job);
            $this->assertNull($out['threw']);
            $this->assertSame(200, $out['status'], 'the pipeline recovers once the coordination lock is free');
            $this->assertSame(1, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: []);
        } finally {
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 3 (Risk A ordering proof): admission runs BEFORE the
     * pre-session cleanup stage. With a store that would saturate cleanup
     * AND a client limit already reached, the rejection must be the
     * admission's 429 — not the cleanup stage's 503 — with no session side
     * effect on either path.
     */
    public function testAdmissionRejectionPrecedesCleanupSaturation(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['cleanup_batch'] = 1; // C=182: this store needs 208 and saturates cleanup
            $override['workload']['client_limit'] = 1; // one admission per window
            $override['workload']['window_seconds'] = 3600;
            for ($i = 0; $i < 10; $i++) {
                file_put_contents($sessionStorage . '/foreign_' . $i, 'x');
            }
            clearstatcache();

            $job = [
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('GET', '/spy'),
            ];

            // Request 1: admission allows (first consume), then the bounded
            // cleanup pass saturates → contained 503, no session file.
            $out = $this->runHarness($job);
            $this->assertNull($out['threw']);
            $this->assertSame(503, $out['status']);
            $this->assertSame('session.cleanup_saturated', $this->errorCode($out['body']));
            $this->assertSecurityHeaders($out['headers']);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: []);

            // Request 2: the admission itself rejects (limit reached) BEFORE
            // the cleanup stage could saturate — 429, not 503 — and still no
            // session file and no controller call.
            $out = $this->runHarness($job);
            $this->assertNull($out['threw']);
            $this->assertSame(429, $out['status'], 'the admission rejection must precede cleanup saturation');
            $this->assertSame('workload.rate_exceeded', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSecurityHeaders($out['headers']);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: [], 'no session side effect on either rejection path');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 6, ADR-0011): route matching produces the
     * required 404/405 BEFORE calculation validation or controller
     * invocation — and only AFTER the every-request admission. Unknown routes
     * are never classified as calculation routes.
     */
    public function testUnknownRouteAndWrongMethodAre404And405AfterAdmission(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);

            // Unknown path with a non-safe method and a body: 404 (localized
            // HTML), never a workload 422 — and the admission was consumed.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('POST', '/missing'),
                'post' => ['scenarios' => [['term_months' => 12]]],
            ]);
            $this->assertNull($out['threw']);
            $this->assertSame(404, $out['status'], 'unknown routes must be 404, never workload-classified');
            $this->assertTrue(str_contains($out['body'], 'Seite nicht gefunden'), 'localized 404 must render');
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(is_file($workloadStorage . '/global.count'), 'the admission must be consumed before the 404');

            // Known path, wrong method: 405 with Allow, after admission.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'server' => $this->server('PUT', '/'),
                'post' => [],
            ]);
            $this->assertNull($out['threw']);
            $this->assertSame(405, $out['status'], 'wrong method must be 405, never workload-classified');
            $this->assertSame('http.method_not_allowed', $this->errorCode($out['body']));
            $this->assertSame('GET', $out['headers']['Allow'] ?? null);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSecurityHeaders($out['headers']);
            $global = json_decode((string)file_get_contents($workloadStorage . '/global.count'), true);
            $this->assertSame(2, $global['count'] ?? null, 'both rejections consumed exactly one admission each');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 6, ADR-0011): calculation routes declare a
     * fail-closed work-descriptor extractor via matched-route metadata. A
     * calculation route missing its required descriptor fails closed (422)
     * AFTER admission and BEFORE CSRF; safe methods are not exempt; unknown
     * routes are never classified. Task 1 ships no production calculation
     * route — the harness registers test-only ones to pin the integration
     * contract.
     */
    public function testCalculationRouteMetadataFailsClosedInThePipeline(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $workloadStorage = $this->tempDir();
            $override = $this->override($sessionStorage, $workloadStorage);

            // Calculation route missing its required descriptor → 422, after
            // exactly one admission, BEFORE CSRF (a missing token would say
            // 403), zero controller calls.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'calc_route' => true,
                'server' => $this->server('POST', '/calc'),
                'post' => [],
            ]);
            $this->assertNull($out['threw']);
            $this->assertSame(422, $out['status'], 'descriptor validation must run before CSRF');
            $this->assertSame('workload.invalid_calculation', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls'], 'descriptor rejection must make zero controller calls');
            $this->assertSecurityHeaders($out['headers']);
            $this->assertTrue(is_file($workloadStorage . '/global.count'), 'admission must be consumed before the descriptor rejection');

            // Present, in-bounds descriptor but NO CSRF token → 403: proves
            // validation passed and CSRF runs after it, before the controller.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'calc_route' => true,
                'server' => $this->server('POST', '/calc'),
                'post' => ['scenarios' => [['term_months' => 12]]],
            ]);
            $this->assertSame(403, $out['status']);
            $this->assertSame('csrf.token_missing', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls']);

            // Out-of-bounds descriptor → 422 with the stable bounds code,
            // again before CSRF.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'calc_route' => true,
                'server' => $this->server('POST', '/calc'),
                'post' => ['scenarios' => [['term_months' => 99999]]],
            ]);
            $this->assertSame(422, $out['status']);
            $this->assertSame('workload.term_out_of_range', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls']);

            // Valid descriptor AND valid CSRF token → the controller runs.
            // The token is issued inside an admitted form controller and used
            // in a second admitted request with the same local cookie jar.
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $override,
                'calc_route' => true,
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    ['method' => 'POST', 'path' => '/calc', 'session_id' => '@A', 'use_token' => 'A', 'token_target' => 'header', 'post' => ['scenarios' => [['term_months' => 12]]]],
                ],
            ]);
            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(2, $flow['workflow']);
            $this->assertSame(200, $flow['workflow'][0]['status']);
            $this->assertTrue($flow['workflow'][0]['csrf']['bound'] ?? false);
            $out = $flow['workflow'][1];
            $this->assertSame(200, $out['status'], 'valid descriptor + valid token must reach the controller');
            $this->assertSame('calc-ok', $out['body']);
            $this->assertSame(1, $out['spy_calls']);

            // Safe methods are NOT exempt when matched-route metadata declares
            // calculation: GET /calcget (extractor always finds no descriptor)
            // fails closed instead of skipping validation.
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'calc_route' => true,
                'server' => $this->server('GET', '/calcget'),
            ]);
            $this->assertSame(422, $out['status'], 'safe methods must not be exempt when metadata declares calculation');
            $this->assertSame('workload.invalid_calculation', $this->errorCode($out['body']));
            $this->assertSame(0, $out['spy_calls'], 'each harness run is an isolated process; the controller must not run');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCleanupIoFailuresRejectContainedBeforeSessionStart(): void
    {
        try {
            $faults = [
                'stat' => 'io_stat',
                'filemtime' => 'io_filemtime',
                'cleanup_open' => 'io_open',
                'cleanup_unlink' => 'io_unlink',
                'cleanup_unlock' => 'io_unlock',
                'cleanup_close' => 'io_close',
            ];
            foreach ($faults as $fault => $reason) {
                $sessionStorage = $this->tempDir();
                $workloadStorage = $this->tempDir();
                $override = $this->override($sessionStorage, $workloadStorage);
                $expired = $sessionStorage . '/sess_expired';
                file_put_contents($expired, 'expired');
                touch($expired, time() - 28800 - 3600);
                clearstatcache();

                $out = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'spy_route' => true,
                    'fault' => $fault,
                    'server' => $this->server('GET', '/spy'),
                ]);
                $this->assertNull($out['threw'], "{$fault} must be contained: " . json_encode($out['threw']));
                $this->assertSame(503, $out['status'], "{$fault} must never produce online 200 or session creation");
                $this->assertSame('session.cleanup_saturated', $this->errorCode($out['body']));
                $this->assertSame($reason, $out['headers']['X-Session-Cleanup-Reason'] ?? null, "{$fault} needs a truthful reason header");
                $this->assertSecurityHeaders($out['headers']);
                $this->assertSame(0, $out['spy_calls'], "{$fault} must prevent controller execution");
                $this->assertFalse($out['session_active'], "{$fault} must prevent an admitted active session");
                $this->assertSame(0, $out['session_start_calls'], "{$fault} must be detected before the native session_start spy");
                $remainingSessions = array_values(array_diff(glob($sessionStorage . '/sess_*') ?: [], [$expired]));
                $this->assertSame([], $remainingSessions, "{$fault} must leave no newly created session file");
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCoordinationLockIoFailuresHaveTruthfulContainedStatus(): void
    {
        try {
            $faults = [
                'lock_open' => 'io_open',
                'lock_chmod' => 'io_chmod',
                'lock_unlock' => 'io_unlock',
                'lock_close' => 'io_close',
            ];
            foreach ($faults as $fault => $reason) {
                $sessionStorage = $this->tempDir();
                $workloadStorage = $this->tempDir();
                $override = $this->override($sessionStorage, $workloadStorage);

                $out = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'spy_route' => true,
                    'fault' => $fault,
                    'server' => $this->server('GET', '/spy'),
                ]);
                $this->assertNull($out['threw'], "{$fault} must be contained: " . json_encode($out['threw']));
                $this->assertSame(503, $out['status'], "{$fault} must not report online success");
                $postStart = in_array($fault, ['lock_unlock', 'lock_close'], true);
                $this->assertSame($postStart ? 'session.post_start_failed' : 'session.cleanup_saturated', $this->errorCode($out['body']));
                $this->assertSame($postStart ? 'FAILED' : 'SATURATED', $out['headers']['X-Session-Cleanup-Status'] ?? null);
                $this->assertSame($reason, $out['headers']['X-Session-Cleanup-Reason'] ?? null);
                $this->assertSecurityHeaders($out['headers']);
                $this->assertSame(0, $out['spy_calls']);
                $expectedStarts = $postStart ? 1 : 0;
                $this->assertSame($expectedStarts, $out['session_start_calls'], "{$fault}: acquisition faults precede start; release faults follow it");
                if ($postStart) {
                    // The persistent fault also fails the rollback lock's
                    // corresponding release, so FAILED (not ROLLED_BACK) and
                    // both the primary and rollback reasons remain visible.
                    $this->assertSame('POST_START', $out['headers']['X-Session-Failure-Phase'] ?? null);
                    $this->assertSame('FAILED', $out['headers']['X-Session-Rollback-Status'] ?? null);
                    $this->assertSame('NEW', $out['headers']['X-Session-Rollback-Classification'] ?? null);
                    $this->assertSame($reason, $out['headers']['X-Session-Rollback-Reason'] ?? null);
                }
                $this->assertFalse($out['session_active'], "{$fault} must not leave an active session");
                $this->assertSame([], glob($sessionStorage . '/sess_*') ?: [], "{$fault} must leave no session file");
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testEndToEndOperationBudgetBoundariesAndReservesOnline(): void
    {
        try {
            // Hand-derived ADR-0015 cost table (work units): previous fixed
            // 121 + identity maximum 20 + native rollback maximum 19 +
            // single-attempt rollback coordination lock 6 = fixed 166.
            // Reserves total 149 before validation; validation brings this to
            // 160 and initial coordination to 166. Lock-only cleanup costs 12,
            // so exact COMPLETE C = 178. Every pre-start case also proves the
            // actual native session_start spy was never called.
            $cases = [
                // 148: apply 104 + identity 20 + rollback 19 leave 5; the
                // 6-unit rollback lock cannot be reserved before validation.
                ['budget' => 148, 'status' => 503, 'cleanup' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => 'false', 'remaining' => 5, 'lock' => false, 'ini_unchanged' => true, 'sessions' => 0, 'spy' => 0, 'active' => false, 'start' => 0, 'fresh' => true],
                // 149: all new reserves fit exactly; validation cannot begin.
                ['budget' => 149, 'status' => 503, 'cleanup' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => 'false', 'remaining' => 0, 'lock' => false, 'ini_unchanged' => true, 'sessions' => 0, 'spy' => 0, 'active' => false, 'start' => 0, 'fresh' => false],
                // 160: reserves + validation fit; initial lock cannot begin.
                ['budget' => 160, 'status' => 503, 'cleanup' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => 'false', 'remaining' => 0, 'lock' => false, 'ini_unchanged' => true, 'sessions' => 0, 'spy' => 0, 'active' => false, 'start' => 0, 'fresh' => false],
                // 166: initial coordination fits and creates the lock file,
                // but cleanup cannot construct its iterator.
                ['budget' => 166, 'status' => 503, 'cleanup' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => 'false', 'remaining' => 0, 'lock' => true, 'ini_unchanged' => true, 'sessions' => 0, 'spy' => 0, 'active' => false, 'start' => 0, 'fresh' => false],
                // C-1 = 177: the lock entry is examined; the final END read
                // is unaffordable and no ini setting/session is applied.
                ['budget' => 177, 'status' => 503, 'cleanup' => 'SATURATED', 'reason' => 'budget', 'examined' => 1, 'end' => 'false', 'remaining' => 0, 'lock' => true, 'ini_unchanged' => true, 'sessions' => 0, 'spy' => 0, 'active' => false, 'start' => 0, 'fresh' => false],
                // C = 178: exact end-to-end COMPLETE, remaining zero.
                ['budget' => 178, 'status' => 200, 'cleanup' => 'COMPLETE', 'reason' => null, 'examined' => 1, 'end' => 'true', 'remaining' => 0, 'lock' => true, 'ini_unchanged' => false, 'sessions' => 1, 'spy' => 1, 'active' => true, 'start' => 1, 'fresh' => false],
                // C+1 = 179 on a fresh lock-only store: one unit remains.
                ['budget' => 179, 'status' => 200, 'cleanup' => 'COMPLETE', 'reason' => null, 'examined' => 1, 'end' => 'true', 'remaining' => 1, 'lock' => true, 'ini_unchanged' => false, 'sessions' => 1, 'spy' => 1, 'active' => true, 'start' => 1, 'fresh' => true],
            ];
            $sessionStorage = null;
            $workloadStorage = null;
            $override = null;
            foreach ($cases as $case) {
                if ($case['fresh'] || $sessionStorage === null || $workloadStorage === null || $override === null) {
                    $sessionStorage = $this->tempDir();
                    $workloadStorage = $this->tempDir();
                    $override = $this->override($sessionStorage, $workloadStorage);
                }
                $override['session']['operation_budget'] = $case['budget'];
                $out = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'spy_route' => true,
                    'server' => $this->server('GET', '/spy'),
                ]);
                $label = 'C=' . $case['budget'];
                $this->assertNull($out['threw'], "{$label} must be contained: " . json_encode($out['threw']));
                $this->assertSame($case['status'], $out['status'], $label);
                $this->assertSame($case['cleanup'], $out['headers']['X-Session-Cleanup-Status'] ?? null, $label);
                $this->assertSame($case['reason'], $out['headers']['X-Session-Cleanup-Reason'] ?? null, $label);
                $this->assertSame((string)$case['examined'], $out['headers']['X-Session-Cleanup-Examined'] ?? null, $label);
                $this->assertSame($case['end'], $out['headers']['X-Session-Cleanup-End-Proven'] ?? null, $label);
                $this->assertSame((string)$case['remaining'], $out['headers']['X-Session-Cleanup-Remaining-Work'] ?? null, $label);
                $this->assertSame((string)$case['budget'], $out['headers']['X-Session-Cleanup-Max-Work'] ?? null, $label);
                $this->assertSame('NOT_REQUIRED', $out['headers']['X-Session-Rollback-Status'] ?? null, $label);
                if ($case['status'] === 503) {
                    $this->assertSame('PRE_START', $out['headers']['X-Session-Failure-Phase'] ?? null, $label);
                } else {
                    $this->assertFalse(isset($out['headers']['X-Session-Failure-Phase']), $label . ': success has no failure phase');
                }
                $this->assertSecurityHeaders($out['headers']);
                $this->assertSame($case['spy'], $out['spy_calls'], $label);
                $this->assertSame($case['active'], $out['session_active'], $label);
                $this->assertSame($case['start'], $out['session_start_calls'], $label . ': native session_start spy boundary');
                $this->assertSame($case['ini_unchanged'], $out['session_ini_unchanged'], $label . ': budget exhaustion must not partially apply ini settings');
                $this->assertCount($case['sessions'], glob($sessionStorage . '/sess_*') ?: [], $label);
                $this->assertSame($case['lock'], is_file($sessionStorage . '/.cleanup.lock'), $label . ': lock side effect/reserve boundary');
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLocaleRuntimeIsRequestScopedAndPersistedStateIsReadOnly(): void
    {
        try {
            $override = $this->override($this->tempDir(), $this->tempDir());
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $override,
                'workflow' => [
                    ['method' => 'GET', 'path' => '/', 'jar_ref' => 'A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'en-GB']],
                    ['method' => 'GET', 'path' => '/', 'jar_ref' => 'B', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']],
                    // Seed persisted state only AFTER this response. The request
                    // itself must still follow its new header, not the old one.
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'session_locale' => 'en-GB'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@B', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'en-GB'], 'session_locale' => ['fr-FR']],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@B', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR']],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@B', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'session_locale' => 'fr-FR'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@B', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'en-GB']],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(8, $flow['workflow']);
            [$aEnglish, $bGerman, $aHeaderNotPersisted, $aPersisted, $bArraySeed, $bArrayIgnored, $bStringSeed, $bStringIgnored] = $flow['workflow'];
            foreach ($flow['workflow'] as $step) {
                $this->assertSame(200, $step['status']);
                $this->assertSecurityHeaders($step['headers']);
            }

            $this->assertTrue(str_contains($aEnglish['body'], '<html lang="en-GB">'));
            $this->assertTrue(str_contains($aEnglish['body'], 'Welcome to OpenWealth'));
            $this->assertSame(null, $aEnglish['locale'] ?? null, 'header negotiation must not persist locale');
            $this->assertSame('unset', $aEnglish['locale_type'] ?? null);

            $this->assertTrue(str_contains($bGerman['body'], '<html lang="de-DE">'));
            $this->assertTrue(str_contains($bGerman['body'], 'Willkommen bei OpenWealth'));
            $this->assertSame(null, $bGerman['locale'] ?? null);

            $this->assertTrue(str_contains($aHeaderNotPersisted['body'], 'Willkommen bei OpenWealth'), 'the first header must not become persisted state');
            $this->assertSame('en-GB', $aHeaderNotPersisted['locale'] ?? null, 'harness seeded this only after the response');
            $this->assertTrue(str_contains($aPersisted['body'], 'Welcome to OpenWealth'), 'valid persisted locale must override the new header');
            $this->assertSame('en-GB', $aPersisted['locale'] ?? null);

            $this->assertTrue(str_contains($bArraySeed['body'], 'Welcome to OpenWealth'));
            $this->assertSame(null, $bArraySeed['locale'] ?? null);
            $this->assertSame('array', $bArraySeed['locale_type'] ?? null);
            $this->assertTrue(str_contains($bArrayIgnored['body'], 'Willkommen bei OpenWealth'), 'invalid persisted arrays must be ignored without a rewrite');
            $this->assertSame(null, $bArrayIgnored['locale'] ?? null);
            $this->assertSame('array', $bArrayIgnored['locale_type'] ?? null);

            $this->assertSame('fr-FR', $bStringSeed['locale'] ?? null);
            $this->assertTrue(str_contains($bStringIgnored['body'], 'Welcome to OpenWealth'), 'invalid persisted strings must not become dictionary paths');
            $this->assertSame('fr-FR', $bStringIgnored['locale'] ?? null, 'invalid persisted state must not be rewritten during scope entry');
            $this->assertSame('string', $bStringIgnored['locale_type'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testBoundedLocaleHeadersCannotBypassAdmissionOrSessionBoundaries(): void
    {
        try {
            $cases = [
                'english_header' => ['en-GB', 'Too many requests'],
                'over_ceiling_header' => [str_repeat('de-DE,', 200), 'Zu viele Anfragen'],
            ];
            foreach ($cases as $label => [$header, $expectedMessage]) {
                $sessionStorage = $this->tempDir();
                $workloadStorage = $this->tempDir();
                $override = $this->override($sessionStorage, $workloadStorage);
                $override['workload']['client_limit'] = 1;
                $override['workload']['window_seconds'] = 3600;

                $first = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'spy_route' => true,
                    'server' => $this->server('GET', '/spy'),
                ]);
                $this->assertSame(200, $first['status'], $label . ': setup request must be admitted');

                $out = $this->runHarness([
                    'mode' => 'run',
                    'config_override' => $override,
                    'spy_route' => true,
                    'server' => $this->server('GET', '/spy', ['HTTP_ACCEPT_LANGUAGE' => $header]),
                ]);
                $this->assertNull($out['threw'], $label . ': ' . json_encode($out['threw']));
                $this->assertSame(429, $out['status'], $label);
                $this->assertSame('workload.rate_exceeded', $this->errorCode($out['body']), $label);
                $this->assertTrue(str_contains($out['body'], $expectedMessage), $label . ': early error must use only the bounded header/default locale');
                $this->assertSame(0, $out['spy_calls'], $label . ': admission rejection must not reach the controller');
                $this->assertSame(0, $out['session_start_calls'], $label . ': locale handling must not start a session before admission');
                $this->assertFalse($out['session_active'], $label);
                $this->assertSecurityHeaders($out['headers']);
                $this->assertTrue(isset($out['headers']['Retry-After']), $label);
                $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: [], $label . ': rejected request must not create or clean session files');

                $global = json_decode((string)file_get_contents($workloadStorage . '/global.count'), true);
                $this->assertSame(1, $global['count'] ?? null, $label . ': one allowed consume and one denied decision, never a bypass/double count');
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testHomeLocaleFormIsLocalizedAndCsrfRedacted(): void
    {
        try {
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $this->override($this->tempDir(), $this->tempDir()),
                'workflow' => [
                    ['method' => 'GET', 'path' => '/', 'jar_ref' => 'A'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'en-GB']],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(2, $flow['workflow']);
            [$de, $en] = $flow['workflow'];
            foreach ([$de, $en] as $step) {
                $this->assertSame(200, $step['status']);
                $this->assertSecurityHeaders($step['headers']);
                $this->assertTrue(str_contains($step['body'], '<form method="post" action="/locale">'));
                $this->assertTrue(str_contains($step['body'], 'name="_csrf" value="[REDACTED]"'));
                $this->assertSame(0, preg_match('~name="_csrf"\s+value="[0-9a-f]{64}"~i', $step['body']));
                $this->assertSame(null, $step['locale'] ?? null, 'rendering a form must not persist locale');
            }

            $this->assertTrue(str_contains($de['body'], '<html lang="de-DE">'));
            $this->assertTrue(str_contains($de['body'], '<label for="locale">Sprache</label>'));
            $this->assertTrue(str_contains($de['body'], '<button type="submit">Sprache wechseln</button>'));
            $this->assertTrue(str_contains($de['body'], '>Deutsch</option>'));
            $this->assertTrue(str_contains($de['body'], '>Englisch</option>'));

            $this->assertTrue(str_contains($en['body'], '<html lang="en-GB">'));
            $this->assertTrue(str_contains($en['body'], '<label for="locale">Language</label>'));
            $this->assertTrue(str_contains($en['body'], '<button type="submit">Switch language</button>'));
            $this->assertTrue(str_contains($en['body'], '>German</option>'));
            $this->assertTrue(str_contains($en['body'], '>English</option>'));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLocaleSwitchRejectsMissingAndInvalidCsrfWithoutPersistence(): void
    {
        try {
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $this->override($this->tempDir(), $this->tempDir()),
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'session_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'post' => ['locale' => 'en-GB'], 'expected_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'post' => ['locale' => 'en-GB', '_csrf' => 'wrong'], 'expected_marker' => 'keep'],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(4, $flow['workflow']);
            [$form, $home, $missing, $invalid] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(200, $home['status']);
            $this->assertSame(403, $missing['status']);
            $this->assertSame(403, $invalid['status']);
            $this->assertSame('csrf.token_missing', $this->errorCode($missing['body']));
            $this->assertSame('csrf.token_invalid', $this->errorCode($invalid['body']));
            foreach ([$missing, $invalid] as $step) {
                $this->assertSame(null, $step['locale'] ?? null, 'CSRF rejection must not select a locale');
                $this->assertSame(true, $step['marker_preserved'] ?? null);
                $this->assertSame(true, $step['csrf_preserved'] ?? null);
                $this->assertSame(true, $step['created_at_preserved'] ?? null);
                $this->assertSecurityHeaders($step['headers']);
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testValidLocaleSwitchPersistsOnlyLocaleAndPreservesSessionData(): void
    {
        try {
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $this->override($this->tempDir(), $this->tempDir()),
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'session_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'use_token' => 'A', 'token_target' => 'body', 'post' => ['locale' => 'en-GB'], 'expected_marker' => 'keep'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'expected_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'post' => ['locale' => 'de-DE', '_csrf' => 'wrong'], 'expected_marker' => 'keep'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'expected_marker' => 'keep'],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(6, $flow['workflow']);
            [$form, $home, $switch, $persisted, $invalidCsrf, $stillPersisted] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(200, $home['status']);
            $this->assertSame(303, $switch['status']);
            $this->assertSame('/', $switch['headers']['Location'] ?? null);
            $this->assertSame('en-GB', $switch['locale'] ?? null);
            $this->assertSame(false, $switch['session_id_changed'] ?? null);
            $this->assertSame(200, $persisted['status']);
            $this->assertTrue(str_contains($persisted['body'], 'Welcome to OpenWealth'), 'persisted locale must override the new header');
            $this->assertSame(403, $invalidCsrf['status']);
            $this->assertSame('csrf.token_invalid', $this->errorCode($invalidCsrf['body']));
            $this->assertTrue(str_contains($invalidCsrf['body'], 'session token is invalid'), 'error must use the persisted English locale');
            $this->assertSame(200, $stillPersisted['status']);
            $this->assertTrue(str_contains($stillPersisted['body'], 'Welcome to OpenWealth'));

            foreach ([$switch, $persisted, $invalidCsrf, $stillPersisted] as $step) {
                $this->assertSame('en-GB', $step['locale'] ?? null);
                $this->assertSame(true, $step['marker_preserved'] ?? null);
                $this->assertSame(true, $step['csrf_preserved'] ?? null);
                $this->assertSame(true, $step['created_at_preserved'] ?? null);
                $this->assertSecurityHeaders($step['headers']);
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLocaleSwitchRejectsInvalidInputWithoutChangingPersistedState(): void
    {
        try {
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $this->override($this->tempDir(), $this->tempDir()),
                'workflow' => [
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'session_marker' => 'keep', 'session_locale' => 'en-GB'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'use_token' => 'A', 'token_target' => 'body', 'post' => ['locale' => 'fr-FR'], 'expected_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'use_token' => 'A', 'token_target' => 'body', 'post' => [], 'expected_marker' => 'keep'],
                    ['method' => 'POST', 'path' => '/locale', 'session_id' => '@A', 'token_ref' => 'A', 'use_token' => 'A', 'token_target' => 'body', 'post' => ['locale' => ['en-GB']], 'expected_marker' => 'keep'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@A', 'token_ref' => 'A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'expected_marker' => 'keep'],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(6, $flow['workflow']);
            [$form, $seed, $unsupported, $missing, $array, $persisted] = $flow['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(200, $seed['status']);
            foreach ([$unsupported, $missing, $array] as $step) {
                $this->assertSame(422, $step['status']);
                $this->assertSame('validation.locale_invalid', $this->errorCode($step['body']));
                $this->assertTrue(str_contains($step['body'], 'supported language'));
                $this->assertFalse(isset($step['headers']['Location']));
                $this->assertSame('en-GB', $step['locale'] ?? null);
                $this->assertSame(true, $step['marker_preserved'] ?? null);
                $this->assertSame(true, $step['csrf_preserved'] ?? null);
                $this->assertSame(true, $step['created_at_preserved'] ?? null);
                $this->assertSecurityHeaders($step['headers']);
            }
            $this->assertSame(200, $persisted['status']);
            $this->assertTrue(str_contains($persisted['body'], 'Welcome to OpenWealth'));
            $this->assertSame('en-GB', $persisted['locale'] ?? null);
            $this->assertSame(true, $persisted['marker_preserved'] ?? null);
            $this->assertSame(true, $persisted['csrf_preserved'] ?? null);
            $this->assertSame(true, $persisted['created_at_preserved'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLocaleQueryAndLogoutDoNotCreateOrLeakState(): void
    {
        try {
            $flow = $this->runHarness([
                'harness' => 'csrf_pipeline',
                'config_override' => $this->override($this->tempDir(), $this->tempDir()),
                'workflow' => [
                    ['method' => 'GET', 'path' => '/?locale=en-GB', 'jar_ref' => 'A', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']],
                    ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'B', 'token_ref' => 'B'],
                    ['method' => 'GET', 'path' => '/', 'session_id' => '@B', 'token_ref' => 'B', 'session_locale' => 'en-GB'],
                    ['method' => 'POST', 'path' => '/logout', 'session_id' => '@B', 'token_ref' => 'B', 'use_token' => 'B', 'token_target' => 'header'],
                    ['method' => 'GET', 'path' => '/', 'jar_ref' => 'C', 'server' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']],
                ],
            ]);

            $this->assertNull($flow['threw'], json_encode($flow['threw']));
            $this->assertCount(5, $flow['workflow']);
            [$query, $form, $seed, $logout, $fresh] = $flow['workflow'];
            $this->assertSame(200, $query['status']);
            $this->assertTrue(str_contains($query['body'], 'Willkommen bei OpenWealth'), 'query input must not select locale');
            $this->assertSame(null, $query['locale'] ?? null);
            $this->assertSame(200, $form['status']);
            $this->assertSame(200, $seed['status']);
            $this->assertSame(200, $logout['status']);
            $this->assertTrue(str_contains($logout['body'], 'Your session data has been deleted'), 'logout must retain the persisted English locale after destruction');
            $this->assertFalse(str_contains($logout['body'], '<form'), 'logout must not render a fresh locale form');
            $this->assertFalse(str_contains($logout['body'], 'name="_csrf"'), 'logout must not issue a fresh CSRF field');
            $this->assertSame(false, $logout['jar_files']['B'] ?? true, 'logout must destroy the server-side session');
            $this->assertSame(200, $fresh['status']);
            $this->assertTrue(str_contains($fresh['body'], 'Willkommen bei OpenWealth'), 'a fresh request must reset retained locale after logout');
            $this->assertSame(null, $fresh['locale'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testOuterCompositionErrorUsesHeaderLocaleWithoutSession(): void
    {
        try {
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => [
                    'session' => ['storage_path' => $this->tempDir()],
                    'workload' => ['storage_path' => $this->tempDir()],
                ],
                'server' => $this->server('GET', '/', ['HTTP_ACCEPT_LANGUAGE' => 'en-GB']),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(500, $out['status']);
            $this->assertTrue(str_contains($out['body'], 'An error occurred'), 'outer error must use the request header locale');
            $this->assertTrue(str_contains($out['body'], 'The request could not be processed'));
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSecurityHeaders($out['headers']);
            $this->assertFalse(str_contains($out['body'], 'RuntimeException'));
            $this->assertFalse(str_contains($out['body'], 'hash'));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testOuterCompositionErrorIgnoresOverCeilingHeaderWithoutSession(): void
    {
        try {
            $sessionStorage = $this->tempDir();
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => [
                    'session' => ['storage_path' => $sessionStorage],
                    'workload' => ['storage_path' => $this->tempDir()],
                ],
                'server' => $this->server('GET', '/', ['HTTP_ACCEPT_LANGUAGE' => str_repeat('de-DE,', 200)]),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(500, $out['status']);
            $this->assertTrue(str_contains($out['body'], 'Ein Fehler ist aufgetreten'), 'over-ceiling header must fall back to the configured default');
            $this->assertTrue(str_contains($out['body'], 'Die Anfrage konnte nicht verarbeitet werden'));
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: []);
            $this->assertSecurityHeaders($out['headers']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    // ------------------------------------------------------------------

    /** @param array<string, string> $extra @return array<string, string> */
    private function server(string $method, string $uri, array $extra = []): array
    {
        return array_merge([
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTPS' => 'on',
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function override(string $sessionStorage, string $workloadStorage): array
    {
        return [
            'session' => ['storage_path' => $sessionStorage],
            'workload' => [
                'storage_path' => $workloadStorage,
                // Contract-format test key (64 lowercase hex from the CSPRNG
                // generator): production composition fails closed without one
                // since fix round 1 (Important 3); the encoding contract is
                // enforced since fix round 2 (Important 7 / ADR-0012).
                'client_hash_key' => bin2hex(random_bytes(32)),
                // Fix round 2 (ADR-0011): path-based route classification is
                // removed; routes declare matched-route metadata in code.
            ],
        ];
    }

    /** @param array<string, mixed> $headers */
    private function assertSecurityHeaders(array $headers): void
    {
        $csp = $headers['Content-Security-Policy'] ?? '';
        $this->assertTrue(str_contains($csp, "frame-ancestors 'none'"), 'CSP with frame-ancestors must be present');
        $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
    }

    private function errorCode(string $body): ?string
    {
        $decoded = json_decode($body, true);
        return is_array($decoded) ? ($decoded['error']['code'] ?? null) : null;
    }

    /** @param array<string, mixed> $job @return array<string, mixed> */
    private function runHarness(array $job): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_pjob_');
        if ($jobFile === false) {
            $this->fail('could not create pipeline job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $harness = ($job['harness'] ?? null) === 'csrf_pipeline'
            ? __DIR__ . '/Fixtures/csrf_pipeline_harness.php'
            : __DIR__ . '/Fixtures/pipeline_harness.php';
        $process = proc_open(
            [PHP_BINARY, $harness, $jobFile, dirname(__DIR__, 3)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start pipeline harness process');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        @unlink($jobFile);
        $out = json_decode($stdout, true);
        if (!is_array($out) || $exit !== 0) {
            $this->fail("pipeline harness failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        // Fix round 2, Minor 7: successful subprocess runs must not emit
        // warnings — stderr is required empty so the zero-warning claim is
        // continuously evidenced, not assumed.
        $this->assertSame('', trim($stderr), 'successful pipeline harness run must not emit warnings/notices on stderr');
        return $out;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/ow_pipe_' . bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function cleanupTempDirs(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
