<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;

/**
 * Full-pipeline CSRF integration tests (M2 Task 1 fix round 4, Risk B).
 *
 * Tokens are issued by an injected provider INSIDE an admitted controller
 * flow. Every session is established by createKernel()->handle() through
 * counter admission; no harness manually applies SessionConfig or starts a
 * session. Token and session-ID values are never emitted by the harness.
 */
final class CsrfMiddlewareTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testCsrfRejectsMissingAndInvalidTokens(): void
    {
        try {
            [$override, $sessionStorage, $workloadStorage] = $this->stores();
            $validHeader = $this->runWorkflow($override, [
                ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                ['method' => 'POST', 'path' => '/csrf-submit', 'session_id' => '@A', 'use_token' => 'A', 'token_target' => 'header'],
            ]);
            $this->assertNull($validHeader['threw'], json_encode($validHeader['threw']));
            $this->assertCount(2, $validHeader['workflow']);
            [$form, $post] = $validHeader['workflow'];
            $this->assertSame(200, $form['status']);
            $this->assertSame(200, $post['status'], 'valid header token must pass through the admitted POST pipeline');
            foreach (['format', 'stable', 'bound', 'active', 'not_in_body'] as $evidence) {
                $this->assertTrue($form['csrf'][$evidence] ?? false, "form evidence {$evidence} must be true");
            }
            $this->assertSame(1, $post['spy_calls']);
            $this->assertSame(1, $post['files_after'], 'both admitted requests share one native session file');
            $this->assertTrue($post['jar_files']['A'] ?? false);
            $global = json_decode((string)file_get_contents($workloadStorage . '/global.count'), true);
            $this->assertSame(2, $global['count'] ?? null, 'each form/POST flow consumed exactly one admission');

            [$bodyOverride] = $this->stores();
            $validBody = $this->runWorkflow($bodyOverride, [
                ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                ['method' => 'POST', 'path' => '/csrf-submit', 'session_id' => '@A', 'use_token' => 'A', 'token_target' => 'body'],
            ]);
            $this->assertNull($validBody['threw']);
            $this->assertSame(200, $validBody['workflow'][0]['status']);
            $this->assertSame(200, $validBody['workflow'][1]['status'], 'valid form-body token must pass');
            $this->assertSame(1, $validBody['workflow'][1]['files_after']);

            $missing = $this->runWorkflow($override, [
                ['method' => 'POST', 'path' => '/csrf-submit'],
            ]);
            $this->assertSame(403, $missing['workflow'][0]['status']);
            $this->assertSame('csrf.token_missing', $this->errorCode($missing['workflow'][0]['body']));
            $this->assertSame(0, $missing['workflow'][0]['spy_calls']);
            $this->assertTrue($missing['workflow'][0]['session_active'], 'session is established through admission before CSRF');

            $invalid = $this->runWorkflow($override, [
                ['method' => 'POST', 'path' => '/csrf-submit', 'server' => ['HTTP_X_CSRF_TOKEN' => str_repeat('0', 64)]],
            ]);
            $this->assertSame(403, $invalid['workflow'][0]['status']);
            $this->assertSame('csrf.token_invalid', $this->errorCode($invalid['workflow'][0]['body']));
            $this->assertSame(0, $invalid['workflow'][0]['spy_calls']);

            foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
                $safe = $this->runWorkflow($override, [
                    ['method' => $method, 'path' => '/csrf-submit'],
                ]);
                $this->assertSame(200, $safe['workflow'][0]['status'], "{$method} must be CSRF-exempt after admission");
                $this->assertSame(1, $safe['workflow'][0]['spy_calls']);
            }
            foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
                $stateChanging = $this->runWorkflow($override, [
                    ['method' => $method, 'path' => '/csrf-submit'],
                ]);
                $this->assertSame(403, $stateChanging['workflow'][0]['status'], "{$method} must require a token");
                $this->assertSame('csrf.token_missing', $this->errorCode($stateChanging['workflow'][0]['body']));
                $this->assertSame(0, $stateChanging['workflow'][0]['spy_calls']);
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCsrfRejectionsCarryLocalizedMessages(): void
    {
        try {
            foreach (['de-DE' => 'de', 'en-GB' => 'en'] as $locale => $lang) {
                [$override] = $this->stores($locale);
                $missing = $this->runWorkflow($override, [
                    ['method' => 'POST', 'path' => '/csrf-submit'],
                ]);
                $this->assertSame(403, $missing['workflow'][0]['status']);
                $decoded = json_decode($missing['workflow'][0]['body'], true);
                $translator = new \OpenWealth\Infrastructure\I18n\Translator($locale, dirname(__DIR__, 3) . '/translations');
                $this->assertSame('csrf.token_missing', is_array($decoded) ? ($decoded['error']['code'] ?? null) : null);
                $this->assertSame($translator->trans('csrf.token_missing'), is_array($decoded) ? ($decoded['error']['message'] ?? null) : null, "external {$lang} dictionary message");

                $invalid = $this->runWorkflow($override, [
                    ['method' => 'POST', 'path' => '/csrf-submit', 'server' => ['HTTP_X_CSRF_TOKEN' => str_repeat('0', 64)]],
                ]);
                $decoded = json_decode($invalid['workflow'][0]['body'], true);
                $this->assertSame('csrf.token_invalid', is_array($decoded) ? ($decoded['error']['code'] ?? null) : null);
                $this->assertSame($translator->trans('csrf.token_invalid'), is_array($decoded) ? ($decoded['error']['message'] ?? null) : null);
            }

            // Optional no-translator behavior is characterized INSIDE an
            // admitted controller flow, not by manually starting a session.
            [$plainOverride] = $this->stores();
            $plain = $this->runWorkflow($plainOverride, [
                ['method' => 'GET', 'path' => '/csrf-plain'],
            ], ['plain_route' => true]);
            $this->assertNull($plain['threw'], json_encode($plain['threw']));
            $this->assertSame(200, $plain['workflow'][0]['status']);
            $this->assertSame(['status' => 403, 'code' => 'csrf.token_missing', 'message' => null], $plain['workflow'][0]['plain']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCsrfTokenIsSessionBoundAndRequiresAnActiveSession(): void
    {
        try {
            [$override] = $this->stores();
            $cross = $this->runWorkflow($override, [
                ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A'],
                ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'B', 'token_ref' => 'B'],
                ['method' => 'POST', 'path' => '/csrf-submit', 'session_id' => '@B', 'use_token' => 'A', 'token_target' => 'header'],
            ]);
            $this->assertNull($cross['threw'], json_encode($cross['threw']));
            $this->assertSame(200, $cross['workflow'][0]['status']);
            $this->assertSame(200, $cross['workflow'][1]['status']);
            $this->assertTrue($cross['workflow'][0]['csrf']['stable'] ?? false, 'token is stable within session A');
            $this->assertTrue($cross['workflow'][1]['csrf']['stable'] ?? false, 'token is stable within session B');
            $this->assertTrue($cross['workflow'][1]['csrf']['distinct_from_A'] ?? false, 'different sessions receive different tokens');
            $this->assertSame(403, $cross['workflow'][2]['status'], 'token A is invalid in session B');
            $this->assertSame('csrf.token_invalid', $this->errorCode($cross['workflow'][2]['body']));
            $this->assertSame(2, $cross['workflow'][2]['files_after']);
            $this->assertTrue($cross['workflow'][2]['jar_files']['A'] ?? false);
            $this->assertTrue($cross['workflow'][2]['jar_files']['B'] ?? false);

            [$freshOverride, $freshSessions, $freshWorkload] = $this->stores();
            $noSession = $this->runWorkflow($freshOverride, [
                ['method' => 'POST', 'path' => '/csrf-submit', 'skip_handle' => true, 'accessor' => 'before', 'direct_validate_no_session' => true],
            ]);
            $step = $noSession['workflow'][0];
            $this->assertSame(false, $step['accessor_before']['returned'] ?? null);
            $this->assertSame('LogicException', $step['accessor_before']['class'] ?? null);
            $this->assertSame(false, $step['direct_validate']['returned'] ?? null);
            $this->assertSame('LogicException', $step['direct_validate']['class'] ?? null);
            $this->assertSame(0, $step['files_before']);
            $this->assertSame(0, $step['files_after']);
            $this->assertFalse($step['session_active']);
            $this->assertSame([], glob($freshSessions . '/sess_*') ?: []);
            $this->assertFalse(is_file($freshWorkload . '/global.count'), 'pre-handle accessor must not consume admission');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testKernelCsrfAccessorIsRequestScopedAndFailsClosedOutsideAdmission(): void
    {
        try {
            [$override] = $this->stores();
            $out = $this->runWorkflow($override, [
                ['method' => 'GET', 'path' => '/csrf-form', 'jar_ref' => 'A', 'token_ref' => 'A', 'accessor' => 'both'],
            ]);
            $this->assertNull($out['threw'], json_encode($out['threw']));
            $step = $out['workflow'][0];
            $this->assertSame(false, $step['accessor_before']['returned'] ?? null, 'pre-handle issuance is unsupported');
            $this->assertSame('LogicException', $step['accessor_before']['class'] ?? null);
            $this->assertSame(0, $step['files_before'], 'pre-handle accessor has no session-file side effect');
            $this->assertSame(200, $step['status'], 'token issuance succeeds inside the admitted controller');
            $this->assertSame(false, $step['accessor_after']['returned'] ?? null, 'post-handle issuance is outside request scope even while the native session is active');
            $this->assertSame('LogicException', $step['accessor_after']['class'] ?? null);
            $this->assertTrue($step['accessor_after']['session_token_unchanged'] ?? false, 'failed post-handle accessor cannot rotate or create a token');
            $this->assertSame(1, $step['files_after']);
            $this->assertTrue($step['jar_files']['A'] ?? false);
            $this->assertFalse(array_key_exists('csrf_token', $step));
            $this->assertFalse(array_key_exists('session_id', $step));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /** @return array{0: array<string, mixed>, 1: string, 2: string} */
    private function stores(?string $locale = null): array
    {
        $session = $this->tempDir();
        $workload = $this->tempDir();
        $override = [
            'session' => ['storage_path' => $session],
            'workload' => [
                'storage_path' => $workload,
                'client_hash_key' => bin2hex(random_bytes(32)),
            ],
        ];
        if ($locale !== null) {
            $override['app']['default_locale'] = $locale;
        }
        return [$override, $session, $workload];
    }

    /**
     * @param array<string, mixed> $override
     * @param list<array<string, mixed>> $steps
     * @param array<string, mixed> $flags
     * @return array<string, mixed>
     */
    private function runWorkflow(array $override, array $steps, array $flags = []): array
    {
        return $this->runHarness(array_merge($flags, [
            'config_override' => $override,
            'workflow' => $steps,
        ]));
    }

    /** @param array<string, mixed> $job @return array<string, mixed> */
    private function runHarness(array $job): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_cjob_');
        if ($jobFile === false) {
            $this->fail('could not create csrf job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/csrf_pipeline_harness.php', $jobFile, dirname(__DIR__, 3)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start csrf pipeline harness process');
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
            $this->fail("csrf pipeline harness failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        $this->assertSame('', trim($stderr), 'successful csrf pipeline run must have empty/classified stderr');
        return $out;
    }

    private function errorCode(string $body): ?string
    {
        $decoded = json_decode($body, true);
        return is_array($decoded) ? ($decoded['error']['code'] ?? null) : null;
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
