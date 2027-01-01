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

            // 3. Token flow across two isolated client contexts: the token
            // issued in context A validates in context B (same cookie jar),
            // proving the session was active before CSRF in both.
            $contextA = $this->runHarness([
                'mode' => 'kernel',
                'config_override' => $override,
                'server' => $this->server('GET', '/'),
                'get_csrf_token' => true,
            ]);
            $this->assertNull($contextA['threw']);
            $this->assertSame(200, $contextA['status']);
            $token = $contextA['csrf_token'];
            $jar = $contextA['session_id'];
            $this->assertTrue(is_string($token) && $token !== '');
            $this->assertTrue($jar !== '');
            $this->assertTrue(is_file($sessionStorage . '/sess_' . $jar), 'context A session file must exist');

            $logout = $this->runHarness([
                'mode' => 'kernel',
                'config_override' => $override,
                'session_id' => $jar,
                'server' => $this->server('POST', '/logout', ['HTTP_X_CSRF_TOKEN' => $token]),
            ]);
            $this->assertNull($logout['threw'], 'valid-token logout must not throw: ' . json_encode($logout['threw']));
            $this->assertSame(200, $logout['status'], 'valid CSRF token must reach the controller');
            $this->assertTrue(str_contains($logout['body'], 'Sitzungsdaten wurden gelöscht'), 'logout confirmation must be rendered');
            $this->assertFalse(is_file($sessionStorage . '/sess_' . $jar), 'logout must destroy the server-side session file');

            // Reusing the destroyed jar: strict mode issues a fresh session
            // and the old token is invalid — server state stays destroyed.
            $reuse = $this->runHarness([
                'mode' => 'kernel',
                'config_override' => $override,
                'session_id' => $jar,
                'server' => $this->server('POST', '/logout', ['HTTP_X_CSRF_TOKEN' => $token]),
            ]);
            $this->assertNull($reuse['threw']);
            $this->assertSame(403, $reuse['status']);
            $this->assertSame('csrf.token_invalid', $this->errorCode($reuse['body']));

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
            $this->assertSame(500, $out['status'], 'production without a high-entropy hash key must not serve requests');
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
                // High-entropy test key: production composition fails closed
                // without one since fix round 1 (Important 3).
                'client_hash_key' => str_repeat('k', 40),
                // Route declarations for the fail-closed payload contract
                // (Important 9): /logout and the test spy route are not
                // calculation routes.
                'non_calculation_paths' => ['/logout', '/spy'],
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
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/pipeline_harness.php', $jobFile, dirname(__DIR__, 3)],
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
