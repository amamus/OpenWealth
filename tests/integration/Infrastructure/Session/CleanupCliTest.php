<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Infrastructure\Session;

use OpenWealth\Tests\Framework\TestCase;

/**
 * Integration tests for the operator-invoked same-store recovery CLI
 * bin/cleanup-sessions (M2 Task 1, fix round 3, Important 3 clarified
 * contract / ADR-0013).
 *
 * The CLI runs ONE bounded cleanup pass over the approved private session
 * store with the SAME validation (SessionConfig::validateStorage) and the
 * SAME operation accounting (SessionCleanup) as the online pre-session
 * stage, under the SAME coordination lock. It starts at the beginning — no
 * cursor file, no seek, no second store, no planning-data copies. Exit 0
 * only after proven END; nonzero SATURATED when the operator-sized budget
 * is insufficient (increase B and rerun); nonzero on invocation,
 * configuration and I/O errors. Output is stable machine-readable JSON
 * without paths, session IDs or financial data.
 *
 * Honest host limitation (recorded in the fix round 3 report): the io_error
 * exit (5) is implemented fail-closed but is NOT deterministically
 * triggerable on this host — storage validation (exactly 0700, owner
 * readable/writable) passes only when iterator construction also succeeds,
 * so the iterator-fault branch is a TOCTOU/exotic-filesystem defensive path.
 */
final class CleanupCliTest extends TestCase
{
    private const ABSOLUTE_SECONDS = 28800;

    /** @var list<string> */
    private array $tempDirs = [];

    public function testSmallBudgetSaturatesThenSufficientBudgetRecoversAndIsIdempotent(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            $freshNames = [];
            for ($i = 0; $i < 5; $i++) {
                $name = 'sess_fresh' . $i;
                $freshNames[] = $name;
                file_put_contents($storage . '/' . $name, 'fresh');
                touch($storage . '/' . $name, $now);
            }
            $expiredNames = [];
            for ($i = 0; $i < 8; $i++) {
                $name = 'sess_expired' . $i;
                $expiredNames[] = $name;
                file_put_contents($storage . '/' . $name, 'expired');
                touch($storage . '/' . $name, $old);
            }
            $foreignNames = ['foreign_a', 'foreign_b', 'foreign_c'];
            foreach ($foreignNames as $name) {
                file_put_contents($storage . '/' . $name, 'x');
            }
            clearstatcache();

            // Small budget: a complete pass costs ~134 work units (incl. the
            // coordination lock entry), so B=40 must saturate explicitly.
            // APFS readdir order is hash-based, so all assertions are
            // order-independent (truthful telemetry, bounded work).
            $expiredBefore = count(glob($storage . '/sess_expired*') ?: []);
            $run = $this->runCli(['--max-work=40', '--project-root=' . $root]);
            $this->assertSame(3, $run['exit'], 'insufficient budget must exit nonzero SATURATED: ' . $run['stdout']);
            $this->assertSame('', trim($run['stderr']), 'successful CLI runs must not emit warnings on stderr');
            $json = $run['json'];
            $this->assertSame('SATURATED', $json['status'] ?? null);
            $this->assertSame('budget', $json['reason'] ?? null);
            $this->assertFalse($json['end_proven'] ?? true, 'END must not be claimed on saturation');
            $this->assertTrue(($json['examined'] ?? 0) > 0, 'examined must be truthful');
            $this->assertTrue(($json['remaining_work'] ?? -1) >= 0, 'work never exceeds B');
            $expiredAfter = count(glob($storage . '/sess_expired*') ?: []);
            $this->assertSame($expiredBefore - $expiredAfter, $json['removed'] ?? null, 'removed telemetry must match actual deletions');
            $this->assertCount(5, glob($storage . '/sess_fresh*') ?: [], 'fresh files are never touched');
            $this->assertCount(3, glob($storage . '/foreign_*') ?: [], 'foreign files are never touched');
            $this->assertTrue($expiredAfter > 0, 'a small budget cannot consume the whole tail');

            // Sufficient budget: proven END, the whole expired tail removed,
            // fresh and foreign files preserved.
            $expiredBefore = count(glob($storage . '/sess_expired*') ?: []);
            $run = $this->runCli(['--max-work=10000', '--project-root=' . $root]);
            $this->assertSame(0, $run['exit'], 'sufficient budget must exit 0 COMPLETE: ' . $run['stdout']);
            $this->assertSame('', trim($run['stderr']));
            $json = $run['json'];
            $this->assertSame('COMPLETE', $json['status'] ?? null);
            $this->assertTrue(array_key_exists('reason', $json) && $json['reason'] === null, 'COMPLETE carries a null reason');
            $this->assertTrue($json['end_proven'] ?? false, 'COMPLETE requires proven END');
            $this->assertSame($expiredBefore, $json['removed'] ?? null, 'the whole remaining expired tail is removed');
            $this->assertSame(0, count(glob($storage . '/sess_expired*') ?: []));
            $this->assertCount(5, glob($storage . '/sess_fresh*') ?: [], 'fresh files preserved');
            $this->assertCount(3, glob($storage . '/foreign_*') ?: [], 'foreign files preserved');

            // No cursor file, no second store, no planning-data copies: the
            // store contains exactly the expected entries plus the empty
            // owner-only coordination lock.
            $entries = array_values(array_diff(scandir($storage) ?: [], ['.', '..']));
            sort($entries);
            $expected = array_merge($freshNames, $foreignNames, ['.cleanup.lock']);
            sort($expected);
            $this->assertSame($expected, $entries, 'no cursor file, no planning-data copies, no second store may appear');
            $this->assertSame(0600, fileperms($storage . '/.cleanup.lock') & 0777, 'the coordination lock is owner-only');
            $this->assertSame(0, filesize($storage . '/.cleanup.lock'), 'the coordination lock stays empty');

            // Output hygiene: stable machine-readable keys, no paths, no
            // session IDs, no financial data.
            foreach (['status', 'reason', 'examined', 'removed', 'delete_failures', 'locked', 'end_proven', 'remaining_work', 'max_work'] as $key) {
                $this->assertTrue(array_key_exists($key, $json), "output must carry the stable key {$key}");
            }
            $this->assertFalse(str_contains($run['stdout'], $storage), 'output must not contain paths');
            $this->assertFalse(str_contains($run['stdout'], 'sess_'), 'output must not contain session IDs');

            // Idempotent further complete pass.
            $run = $this->runCli(['--max-work=10000', '--project-root=' . $root]);
            $this->assertSame(0, $run['exit']);
            $this->assertSame('COMPLETE', $run['json']['status'] ?? null);
            $this->assertSame(0, $run['json']['removed'] ?? null, 'a further complete pass removes nothing (idempotent)');
            $this->assertCount(5, glob($storage . '/sess_fresh*') ?: []);
        } finally {
            $this->removeTree($root);
        }
    }

    public function testFreshForeignLockedAndActiveFilesArePreservedButCharged(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $lockHandle = null;
        try {
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            file_put_contents($storage . '/sess_fresh', 'fresh');
            touch($storage . '/sess_fresh', $now);
            file_put_contents($storage . '/foreign_file', 'x');
            // Expired but LOCKED (an in-flight/active session): the CLI must
            // skip it, count it truthfully as locked, and leave it untouched.
            file_put_contents($storage . '/sess_active', 'active');
            touch($storage . '/sess_active', $old);
            $lockHandle = fopen($storage . '/sess_active', 'r');
            $this->assertTrue(is_resource($lockHandle));
            $this->assertTrue(flock($lockHandle, LOCK_EX | LOCK_NB), 'the test process must hold the active session file lock');
            // One expired, unlocked file: proof that deletion still happens.
            file_put_contents($storage . '/sess_expired', 'expired');
            touch($storage . '/sess_expired', $old);
            clearstatcache();

            $run = $this->runCli(['--max-work=10000', '--project-root=' . $root]);
            $this->assertSame(0, $run['exit'], 'sufficient budget completes: ' . $run['stdout']);
            $this->assertSame('', trim($run['stderr']));
            $json = $run['json'];
            $this->assertSame('COMPLETE', $json['status'] ?? null);
            $this->assertSame(1, $json['removed'] ?? null, 'only the expired unlocked file is removed');
            $this->assertTrue(($json['locked'] ?? 0) >= 1, 'the locked active file is counted truthfully as locked');
            $this->assertTrue(($json['examined'] ?? 0) >= 4, 'every traversed entry is charged (fresh, foreign, locked, expired)');
            $this->assertTrue(is_file($storage . '/sess_active'), 'the locked active file remains untouched');
            $this->assertTrue(is_file($storage . '/sess_fresh'), 'the fresh file remains untouched');
            $this->assertTrue(is_file($storage . '/foreign_file'), 'the foreign file remains untouched');
            $this->assertFalse(is_file($storage . '/sess_expired'), 'the expired unlocked file is removed');
        } finally {
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            $this->removeTree($root);
        }
    }

    public function testConcurrentCoordinationLockSaturates(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $lockHandle = null;
        try {
            file_put_contents($storage . '/sess_expired', 'expired');
            touch($storage . '/sess_expired', time() - self::ABSOLUTE_SECONDS - 3600);
            // Hold the same-store coordination lock from THIS process.
            $lockFile = $storage . '/.cleanup.lock';
            file_put_contents($lockFile, '');
            chmod($lockFile, 0600);
            $lockHandle = fopen($lockFile, 'r+');
            $this->assertTrue(is_resource($lockHandle));
            $this->assertTrue(flock($lockHandle, LOCK_EX | LOCK_NB));
            clearstatcache();

            $run = $this->runCli(['--max-work=10000', '--project-root=' . $root]);
            $this->assertSame(3, $run['exit'], 'an unacquirable coordination lock must saturate: ' . $run['stdout']);
            $json = $run['json'];
            $this->assertSame('SATURATED', $json['status'] ?? null);
            $this->assertSame('lock', $json['reason'] ?? null);
            $this->assertFalse($json['end_proven'] ?? true);
            $this->assertSame(0, $json['examined'] ?? null, 'no cleanup work may run without the lock');
            $this->assertTrue(is_file($storage . '/sess_expired'), 'no deletion may happen without the lock');

            // Release: the same invocation now completes.
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
            $lockHandle = null;
            $run = $this->runCli(['--max-work=10000', '--project-root=' . $root]);
            $this->assertSame(0, $run['exit'], 'the CLI recovers once the lock is free: ' . $run['stdout']);
            $this->assertSame('COMPLETE', $run['json']['status'] ?? null);
            $this->assertFalse(is_file($storage . '/sess_expired'));
        } finally {
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            $this->removeTree($root);
        }
    }

    public function testInvalidInvocationAndConfigurationErrorsAreStableAndDiscloseNothing(): void
    {
        $root = $this->makeProjectRoot();
        try {
            // Invalid invocations → exit 2 with a stable error code.
            foreach ([[], ['--max-work=0'], ['--max-work=abc'], ['--max-work=100', '--bogus=1'], ['--max-work=-5']] as $args) {
                $run = $this->runCli($args);
                $this->assertSame(2, $run['exit'], 'invalid invocation must exit 2: ' . json_encode($args));
                $this->assertSame('ERROR', $run['json']['status'] ?? null);
                $this->assertSame('invalid_invocation', $run['json']['error'] ?? null);
            }

            // Nonexistent project root → configuration error, exit 4.
            $missing = $root . '/does-not-exist';
            $run = $this->runCli(['--max-work=100', '--project-root=' . $missing]);
            $this->assertSame(4, $run['exit']);
            $this->assertSame('configuration_error', $run['json']['error'] ?? null);
            $this->assertFalse(str_contains($run['stdout'], $missing), 'configuration errors must not disclose paths');

            // Project root whose session storage is missing → exit 4.
            $broken = $this->makeProjectRoot();
            try {
                rmdir($broken . '/storage/sessions');
                $run = $this->runCli(['--max-work=100', '--project-root=' . $broken]);
                $this->assertSame(4, $run['exit']);
                $this->assertSame('configuration_error', $run['json']['error'] ?? null);
                $this->assertFalse(str_contains($run['stdout'], $broken), 'configuration errors must not disclose paths');
            } finally {
                $this->removeTree($broken);
            }
        } finally {
            $this->removeTree($root);
        }
    }

    public function testRequiredCleanupIoFailuresExitNonzeroWithTruthfulStatus(): void
    {
        $faults = [
            'stat' => 'io_stat',
            'filemtime' => 'io_filemtime',
            'cleanup_open' => 'io_open',
            'cleanup_unlink' => 'io_unlink',
            'cleanup_unlock' => 'io_unlock',
            'cleanup_close' => 'io_close',
        ];
        foreach ($faults as $fault => $reason) {
            $root = $this->makeProjectRoot();
            $storage = $root . '/storage/sessions';
            try {
                $expired = $storage . '/sess_expired';
                file_put_contents($expired, 'expired');
                touch($expired, time() - self::ABSOLUTE_SECONDS - 3600);
                clearstatcache();

                $run = $this->runCli(['--max-work=10000', '--project-root=' . $root], $fault);
                $this->assertSame(3, $run['exit'], "{$fault} must never produce CLI exit 0: " . $run['stdout']);
                $this->assertSame('', trim($run['stderr']), "{$fault} must not emit unclassified stderr");
                $this->assertSame('SATURATED', $run['json']['status'] ?? null);
                $this->assertSame($reason, $run['json']['reason'] ?? null);
                $this->assertTrue($run['json']['end_proven'] ?? false, "{$fault}: END telemetry remains independent of I/O failure status");
                $this->assertTrue(($run['json']['io_failures'] ?? 0) >= 1, "{$fault} must be present in CLI telemetry");
            } finally {
                $this->removeTree($root);
            }
        }
    }

    public function testCoordinationLockIoFailuresExitNonzeroWithTruthfulStatus(): void
    {
        $faults = [
            'lock_open' => 'io_open',
            'lock_chmod' => 'io_chmod',
            'lock_unlock' => 'io_unlock',
            'lock_close' => 'io_close',
        ];
        foreach ($faults as $fault => $reason) {
            $root = $this->makeProjectRoot();
            try {
                $run = $this->runCli(['--max-work=10000', '--project-root=' . $root], $fault);
                $this->assertSame(3, $run['exit'], "{$fault} must never produce CLI exit 0: " . $run['stdout']);
                $this->assertSame('', trim($run['stderr']));
                $this->assertSame('SATURATED', $run['json']['status'] ?? null);
                $this->assertSame($reason, $run['json']['reason'] ?? null);
                $this->assertTrue(($run['json']['io_failures'] ?? 0) >= 1, "{$fault} must be present in CLI telemetry");
            } finally {
                $this->removeTree($root);
            }
        }
    }

    public function testEndToEndOperationBudgetBoundariesAndReservesCli(): void
    {
        $roots = [];
        try {
            // Hand-derived CLI cost: validation 11 + coordination acquire/
            // release reserves 6 = 17 fixed work. Lock-only cleanup costs 12,
            // including its final END read, so exact COMPLETE B = 29. CLI has
            // no apply/session_start package; online has 149 additional fixed units
            // (apply/start 104 + identity 20 + native rollback 19 + rollback lock 6).
            $cases = [
                ['budget' => 10, 'exit' => 3, 'status' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => false, 'remaining' => 0, 'lock' => false, 'fresh' => true],
                ['budget' => 16, 'exit' => 3, 'status' => 'SATURATED', 'reason' => 'budget', 'examined' => 0, 'end' => false, 'remaining' => 5, 'lock' => false, 'fresh' => false],
                ['budget' => 28, 'exit' => 3, 'status' => 'SATURATED', 'reason' => 'budget', 'examined' => 1, 'end' => false, 'remaining' => 0, 'lock' => true, 'fresh' => false],
                ['budget' => 29, 'exit' => 0, 'status' => 'COMPLETE', 'reason' => null, 'examined' => 1, 'end' => true, 'remaining' => 0, 'lock' => true, 'fresh' => false],
                ['budget' => 30, 'exit' => 0, 'status' => 'COMPLETE', 'reason' => null, 'examined' => 1, 'end' => true, 'remaining' => 1, 'lock' => true, 'fresh' => true],
            ];
            $root = null;
            foreach ($cases as $case) {
                if ($case['fresh'] || $root === null) {
                    $root = $this->makeProjectRoot();
                    $roots[] = $root;
                }
                $storage = $root . '/storage/sessions';
                $run = $this->runCli(['--max-work=' . $case['budget'], '--project-root=' . $root]);
                $label = 'B=' . $case['budget'];
                $this->assertSame($case['exit'], $run['exit'], $label . ': ' . $run['stdout']);
                $this->assertSame('', trim($run['stderr']), $label);
                $json = $run['json'];
                $this->assertSame($case['status'], $json['status'] ?? null, $label);
                $this->assertSame($case['reason'], $json['reason'] ?? null, $label);
                $this->assertSame($case['examined'], $json['examined'] ?? null, $label);
                $this->assertSame($case['end'], $json['end_proven'] ?? null, $label);
                $this->assertSame($case['remaining'], $json['remaining_work'] ?? null, $label);
                $this->assertSame($case['budget'], $json['max_work'] ?? null, $label);
                $this->assertSame(0, $json['io_failures'] ?? null, $label);
                $this->assertSame($case['lock'], is_file($storage . '/.cleanup.lock'), $label . ': validation/lock-release reserve boundary');
                $this->assertSame([], glob($storage . '/sess_*') ?: [], $label . ': CLI never starts a session');
            }
        } finally {
            foreach ($roots as $dir) {
                $this->removeTree($dir);
            }
        }
    }

    /**
     * Minimal temp project root: public/, a 0700 private session store and a
     * config/app.php carrying only the session section (all other keys fall
     * back to the documented defaults).
     */
    private function makeProjectRoot(): string
    {
        $root = sys_get_temp_dir() . '/ow_cleanupcli_' . bin2hex(random_bytes(6));
        mkdir($root . '/public', 0700, true);
        mkdir($root . '/storage/sessions', 0700, true);
        mkdir($root . '/config', 0700, true);
        $config = "<?php\ndeclare(strict_types=1);\nreturn [\n    'session' => [\n"
            . "        'storage_path' => " . var_export($root . '/storage/sessions', true) . ",\n"
            . "        'idle_seconds' => 1800,\n"
            . "        'absolute_seconds' => " . self::ABSOLUTE_SECONDS . ",\n"
            . "        'cleanup_batch' => 100,\n"
            . "    ],\n];\n";
        file_put_contents($root . '/config/app.php', $config);
        $this->tempDirs[] = $root;
        return $root;
    }

    /**
     * @param list<string> $args
     * @return array{exit: int, stdout: string, stderr: string, json: mixed}
     */
    private function runCli(array $args, ?string $fault = null): array
    {
        $repoRoot = dirname(__DIR__, 4);
        $cmd = [PHP_BINARY];
        if ($fault !== null) {
            $cmd[] = '-d';
            $cmd[] = 'auto_prepend_file=' . $repoRoot . '/tests/fixtures/session_operation_faults.php';
        }
        $cmd[] = $repoRoot . '/bin/cleanup-sessions';
        $cmd = array_merge($cmd, $args);
        $env = $fault === null ? null : array_merge(getenv(), ['OW_SESSION_FAULT' => $fault]);
        $process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($process)) {
            $this->fail('could not start the cleanup CLI process');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr, 'json' => json_decode($stdout, true)];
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
