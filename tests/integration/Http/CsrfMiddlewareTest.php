<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;

/**
 * CSRF middleware integration tests (M2 Task 1, slice 1C).
 *
 * CsrfMiddleware fail-closes without an active native session, so these
 * tests drive it through isolated PHP subprocesses against real session
 * storage (see Fixtures/csrf_harness.php).
 */
final class CsrfMiddlewareTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testCsrfRejectsMissingAndInvalidTokens(): void
    {
        try {
            $storage = $this->tempDir();
            $override = ['session' => ['storage_path' => $storage]];

            // Establish a session and its token.
            $first = $this->runHarness(['config_override' => $override, 'action' => 'token']);
            $this->assertNull($first['threw'], 'token issuance must not throw: ' . json_encode($first['threw']));
            $this->assertSame([], $first['missing']);
            $token = $first['token'];
            $this->assertTrue(is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token) === 1, 'token must be 256-bit hex');
            $this->assertSame($token, $first['session_token'], 'token must be bound to the server-side session');
            $jar = $first['session_id'];
            $this->assertTrue($jar !== '');

            // Missing token on a state-changing request: 403.
            $missing = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => 'POST']);
            $this->assertNull($missing['threw']);
            $this->assertSame(['status' => 403, 'code' => 'csrf.token_missing'], $missing['result']);

            // Invalid token: 403.
            $invalid = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => 'POST', 'header_token' => str_repeat('0', 64)]);
            $this->assertNull($invalid['threw']);
            $this->assertSame(['status' => 403, 'code' => 'csrf.token_invalid'], $invalid['result']);

            // Valid token via header: passes (result null).
            $validHeader = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => 'POST', 'header_token' => $token]);
            $this->assertNull($validHeader['threw']);
            $this->assertNull($validHeader['result'], 'valid header token must pass');

            // Valid token via form body field: passes.
            $validBody = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => 'POST', 'body_token' => $token]);
            $this->assertNull($validBody['threw']);
            $this->assertNull($validBody['result'], 'valid body token must pass');

            // Safe methods never require a token.
            foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
                $safe = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => $method]);
                $this->assertNull($safe['threw']);
                $this->assertNull($safe['result'], "{$method} must be exempt from CSRF");
            }

            // Other state-changing methods require the token.
            foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
                $stateChanging = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => $method]);
                $this->assertSame(['status' => 403, 'code' => 'csrf.token_missing'], $stateChanging['result'], "{$method} must require a token");
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 1 (Important 8): with a translator wired (job locale), CSRF
     * rejections carry the localized equivalent message from the external
     * dictionaries alongside the stable technical code — in both locales;
     * without one they stay code-only.
     */
    public function testCsrfRejectionsCarryLocalizedMessages(): void
    {
        try {
            $storage = $this->tempDir();
            $override = ['session' => ['storage_path' => $storage]];
            $first = $this->runHarness(['config_override' => $override, 'action' => 'token']);
            $jar = $first['session_id'];
            $this->assertTrue($jar !== '');

            foreach (['de-DE' => 'de', 'en-GB' => 'en'] as $locale => $lang) {
                $missing = $this->runHarness([
                    'config_override' => $override,
                    'session_id' => $jar,
                    'action' => 'validate',
                    'method' => 'POST',
                    'locale' => $locale,
                ]);
                $this->assertNull($missing['threw']);
                $this->assertSame(['status' => 403, 'code' => 'csrf.token_missing'], $missing['result'], 'the technical code must stay stable');
                $this->assertTrue(is_string($missing['message']) && $missing['message'] !== '', "{$locale} rejection must carry a localized message");
                $translator = new \OpenWealth\Infrastructure\I18n\Translator($locale, dirname(__DIR__, 3) . '/translations');
                $this->assertSame($translator->trans('csrf.token_missing'), $missing['message'], "the message must come from the external {$lang} dictionary");

                $invalid = $this->runHarness([
                    'config_override' => $override,
                    'session_id' => $jar,
                    'action' => 'validate',
                    'method' => 'POST',
                    'header_token' => str_repeat('0', 64),
                    'locale' => $locale,
                ]);
                $this->assertSame(['status' => 403, 'code' => 'csrf.token_invalid'], $invalid['result']);
                $this->assertSame($translator->trans('csrf.token_invalid'), $invalid['message']);
            }

            // Without a wired translator the response stays code-only.
            $plain = $this->runHarness(['config_override' => $override, 'session_id' => $jar, 'action' => 'validate', 'method' => 'POST']);
            $this->assertSame(['status' => 403, 'code' => 'csrf.token_missing'], $plain['result']);
            $this->assertNull($plain['message'], 'no translator must mean code-only');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCsrfTokenIsSessionBoundAndRequiresAnActiveSession(): void
    {
        try {
            $storage = $this->tempDir();
            $override = ['session' => ['storage_path' => $storage]];

            // Token is stable within one session across repeated calls.
            $first = $this->runHarness(['config_override' => $override, 'action' => 'token', 'token_calls' => 3]);
            $this->assertNull($first['threw']);
            $this->assertSame([$first['tokens'][0], $first['tokens'][0], $first['tokens'][0]], $first['tokens'], 'token must be stable within a session');
            $jarA = $first['session_id'];
            $tokenA = $first['token'];

            // A different session gets a different token; token A is invalid there.
            $second = $this->runHarness(['config_override' => $override, 'action' => 'token']);
            $this->assertNull($second['threw']);
            $jarB = $second['session_id'];
            $this->assertTrue($jarA !== $jarB);
            $this->assertTrue($second['token'] !== $tokenA, 'tokens must differ across sessions');

            $crossSession = $this->runHarness(['config_override' => $override, 'session_id' => $jarB, 'action' => 'validate', 'method' => 'POST', 'header_token' => $tokenA]);
            $this->assertSame(['status' => 403, 'code' => 'csrf.token_invalid'], $crossSession['result'], 'token from session A must be invalid in session B');

            // Without an active session the middleware fails closed (loudly).
            $noSession = $this->runHarness(['config_override' => $override, 'action' => 'validate_no_session', 'method' => 'POST']);
            $this->assertSame('LogicException', $noSession['threw']['class'] ?? null, 'CSRF without an active session must fail closed');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    // ------------------------------------------------------------------

    /** @param array<string, mixed> $job @return array<string, mixed> */
    private function runHarness(array $job): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_cjob_');
        if ($jobFile === false) {
            $this->fail('could not create csrf job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/csrf_harness.php', $jobFile, dirname(__DIR__, 3)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start csrf harness process');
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
            $this->fail("csrf harness failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        // Fix round 2, Minor 7: successful subprocess runs must not emit
        // warnings — stderr is required empty so the zero-warning claim is
        // continuously evidenced, not assumed.
        $this->assertSame('', trim($stderr), 'successful csrf harness run must not emit warnings/notices on stderr');
        return $out;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/ow_csrf_' . bin2hex(random_bytes(6));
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
