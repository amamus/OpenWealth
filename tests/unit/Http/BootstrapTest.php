<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Tests\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/src/bootstrap.php';

/**
 * Unit tests for the bootstrap composition helpers added in fix round 1:
 * bounded body reading, list-atomic configuration merging and strict
 * raw-body config validation.
 */
final class BootstrapTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testReadBoundedReadsAtMostMaxPlusOneBytes(): void
    {
        $stream = $this->memoryStream(str_repeat('a', 1_000_000));
        $result = \OpenWealth\readBounded($stream, 100);
        $this->assertSame(101, strlen($result), 'read must be capped at maxBytes + 1');
        fclose($stream);

        $stream = $this->memoryStream(str_repeat('b', 100));
        $this->assertSame(100, strlen(\OpenWealth\readBounded($stream, 100)), 'exactly maxBytes is fully read');
        fclose($stream);

        $stream = $this->memoryStream('short');
        $this->assertSame('short', \OpenWealth\readBounded($stream, 100));
        fclose($stream);

        $stream = $this->memoryStream('');
        $this->assertSame('', \OpenWealth\readBounded($stream, 100));
        fclose($stream);
    }

    public function testReadRawBodyValidatesConfigAndReadsEmptyCliInput(): void
    {
        // Wrong-typed limit must fail closed instead of being silently replaced.
        $this->assertThrows(
            static fn() => \OpenWealth\readRawBody(['http' => ['max_body_bytes' => '65536']]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => \OpenWealth\readRawBody(['http' => ['max_body_bytes' => -1]]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => \OpenWealth\readRawBody(['http' => 'not-an-array']),
            \InvalidArgumentException::class
        );
        // Immediate-pass characterization: in CLI, php://input is empty, so a
        // valid config yields an empty body (the bounded-read logic itself is
        // proven above with memory streams).
        $this->assertSame('', \OpenWealth\readRawBody(['http' => ['max_body_bytes' => 65536]]));
        $this->assertSame('', \OpenWealth\readRawBody([]));
    }

    public function testMergeConfigReplacesListsAtomically(): void
    {
        // Clearing a list must remove ALL base entries (array_replace_recursive
        // would keep trailing entries — the review finding).
        $merged = \OpenWealth\mergeConfig(
            ['workload' => ['trusted_proxies' => ['10.0.0.1', '10.0.0.2', '10.0.0.3'], 'client_limit' => 100]],
            ['workload' => ['trusted_proxies' => []]]
        );
        $this->assertSame([], $merged['workload']['trusted_proxies'], 'empty override must clear the whole list');
        $this->assertSame(100, $merged['workload']['client_limit'], 'sibling keys must be preserved');

        // A shorter list replaces atomically — no trailing base entries.
        $merged = \OpenWealth\mergeConfig(
            ['workload' => ['trusted_proxies' => ['10.0.0.1', '10.0.0.2', '10.0.0.3']]],
            ['workload' => ['trusted_proxies' => ['192.168.0.1']]]
        );
        $this->assertSame(['192.168.0.1'], $merged['workload']['trusted_proxies']);

        // List over assoc and assoc over list are type changes: override wins.
        $merged = \OpenWealth\mergeConfig(['l' => ['k' => 'v']], ['l' => [1, 2]]);
        $this->assertSame([1, 2], $merged['l']);
        $merged = \OpenWealth\mergeConfig(['l' => [1, 2]], ['l' => ['k' => 'v']]);
        $this->assertSame(['k' => 'v'], $merged['l']);
    }

    public function testMergeConfigKeepsRecursiveAssocMergeAndScalarOverrides(): void
    {
        $merged = \OpenWealth\mergeConfig(
            ['session' => ['storage_path' => '/a', 'idle_seconds' => 1800], 'app' => ['environment' => 'production']],
            ['session' => ['storage_path' => '/b'], 'app' => ['environment' => 'development']]
        );
        $this->assertSame('/b', $merged['session']['storage_path']);
        $this->assertSame(1800, $merged['session']['idle_seconds'], 'untouched nested keys survive');
        $this->assertSame('development', $merged['app']['environment']);

        $merged = \OpenWealth\mergeConfig(['a' => ['x' => 1]], ['a' => 5]);
        $this->assertSame(5, $merged['a'], 'scalar override replaces an array');
        $merged = \OpenWealth\mergeConfig(['a' => 5], ['a' => ['x' => 1]]);
        $this->assertSame(['x' => 1], $merged['a'], 'array override replaces a scalar');
    }

    public function testResolveWorkloadHashKeyFailsClosedOutsideDevelopment(): void
    {
        $previous = getenv('OPENWEALTH_WORKLOAD_HASH_KEY');
        putenv('OPENWEALTH_WORKLOAD_HASH_KEY'); // deterministic: no env override
        try {
            $projectRoot = $this->fakeProjectRoot();

            // Production default with no override anywhere: fail closed.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['app' => ['environment' => 'production'], 'workload' => ['client_hash_key' => null]], $projectRoot),
                \RuntimeException::class
            );
            // Missing app section entirely still defaults to production: fail closed.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey([], $projectRoot),
                \RuntimeException::class
            );
            // A short override violates the encoding contract: fail closed.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => 'short']], $projectRoot),
                \RuntimeException::class
            );
            // The controller's 32-character repeated-a probe is rejected
            // under the 64-lowercase-hex encoding contract (fix round 2,
            // Important 7 / ADR-0012).
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => str_repeat('a', 32)]], $projectRoot),
                \RuntimeException::class,
                'the 32-character repeated-a probe must be rejected'
            );
            // Malformed encodings are rejected: wrong length, uppercase,
            // non-hex, prefixed. FORMAT validation only — entropy comes from
            // the CSPRNG generator, not from these checks (ADR-0012).
            foreach ([
                '63 chars' => str_repeat('a', 63),
                '65 chars' => str_repeat('a', 65),
                'uppercase' => str_repeat('A', 64),
                'non-hex' => str_repeat('g', 64),
                'prefixed' => 'test-key-' . bin2hex(random_bytes(16)),
            ] as $label => $malformed) {
                $this->assertThrows(
                    static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => $malformed]], $projectRoot),
                    \RuntimeException::class,
                    "malformed key ({$label}) must be rejected"
                );
            }
            // The committed public development key must never be selected in production.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => \OpenWealth\DEV_WORKLOAD_HASH_KEY]], $projectRoot),
                \RuntimeException::class
            );
            // The previously committed public fallback key is refused even
            // when explicitly configured outside development.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => 'openwealth-dev-only-workload-hash-key']], $projectRoot),
                \RuntimeException::class
            );
            // A contract-format override (64 lowercase hex from the CSPRNG
            // generator) is accepted. Format validation only — see ADR-0012.
            $key = bin2hex(random_bytes(32));
            $this->assertSame($key, \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => $key]], $projectRoot));

            // Wrong-typed configuration fails closed with InvalidArgumentException.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['workload' => ['client_hash_key' => 42]], $projectRoot),
                \InvalidArgumentException::class
            );
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(['app' => ['environment' => 42]], $projectRoot),
                \InvalidArgumentException::class
            );
        } finally {
            putenv('OPENWEALTH_WORKLOAD_HASH_KEY');
            if ($previous !== false) {
                putenv('OPENWEALTH_WORKLOAD_HASH_KEY=' . $previous);
            }
            $this->cleanupTempDirs();
        }
    }

    public function testResolveWorkloadHashKeyHonoursDevelopmentAndOverrideSources(): void
    {
        $previous = getenv('OPENWEALTH_WORKLOAD_HASH_KEY');
        putenv('OPENWEALTH_WORKLOAD_HASH_KEY');
        try {
            $projectRoot = $this->fakeProjectRoot();

            // Only an EXPLICIT development configuration may use the clearly
            // labeled non-production key when no override exists.
            $key = \OpenWealth\resolveWorkloadHashKey(['app' => ['environment' => 'development'], 'workload' => ['client_hash_key' => null]], $projectRoot);
            $this->assertSame(\OpenWealth\DEV_WORKLOAD_HASH_KEY, $key);
            $this->assertTrue(str_contains($key, 'DEV-ONLY-NOT-FOR-PRODUCTION'), 'the development key must be clearly labeled');

            // An explicit override wins in development too. Recorded contract
            // correction (fix round 2, ADR-0012): overrides must satisfy the
            // 64-lowercase-hex encoding contract in every environment.
            $override = bin2hex(random_bytes(32));
            $this->assertSame($override, \OpenWealth\resolveWorkloadHashKey(
                ['app' => ['environment' => 'development'], 'workload' => ['client_hash_key' => $override]],
                $projectRoot
            ));

            // A malformed override fails closed in development too — no
            // silent fallback to the labeled development key.
            $this->assertThrows(
                static fn() => \OpenWealth\resolveWorkloadHashKey(
                    ['app' => ['environment' => 'development'], 'workload' => ['client_hash_key' => 'not-a-contract-key']],
                    $projectRoot
                ),
                \RuntimeException::class,
                'a malformed development override must fail closed, not silently fall back'
            );

            // The environment variable is honoured as an override source.
            putenv('OPENWEALTH_WORKLOAD_HASH_KEY=' . $override);
            $this->assertSame($override, \OpenWealth\resolveWorkloadHashKey(['app' => ['environment' => 'production']], $projectRoot));
            putenv('OPENWEALTH_WORKLOAD_HASH_KEY');

            // The gitignored secrets file is honoured as an override source
            // (contract-format key, ADR-0012).
            $secret = bin2hex(random_bytes(32));
            file_put_contents(
                $projectRoot . '/config/secrets.php',
                '<?php return ["workload_hash_key" => ' . var_export($secret, true) . '];'
            );
            $this->assertSame($secret, \OpenWealth\resolveWorkloadHashKey(['app' => ['environment' => 'production']], $projectRoot));
        } finally {
            putenv('OPENWEALTH_WORKLOAD_HASH_KEY');
            if ($previous !== false) {
                putenv('OPENWEALTH_WORKLOAD_HASH_KEY=' . $previous);
            }
            $this->cleanupTempDirs();
        }
    }

    public function testBuildWorkloadCounterStoreValidatesStrictly(): void
    {
        try {
            $projectRoot = $this->fakeProjectRoot();
            $storage = $projectRoot . '/storage/workload';
            mkdir($storage, 0700, true);

            // Absent keys fall back to the documented defaults; a valid
            // private store outside public/ is accepted.
            $store = \OpenWealth\buildWorkloadCounterStore(['workload' => ['storage_path' => $storage]], $projectRoot);
            $this->assertTrue($store instanceof \OpenWealth\Infrastructure\Security\WorkloadCounterStore);

            // Wrong-typed or invalid PRESENT values fail closed instead of
            // being silently replaced with defaults (review round 1,
            // Important 4).
            foreach (['window_seconds' => '60', 'client_limit' => 1.5, 'global_limit' => -1, 'max_client_buckets' => 'x'] as $key => $value) {
                $this->assertThrows(
                    static fn() => \OpenWealth\buildWorkloadCounterStore(['workload' => ['storage_path' => $storage, $key => $value]], $projectRoot),
                    \InvalidArgumentException::class,
                    "workload.{$key} must be validated strictly"
                );
            }
            $this->assertThrows(
                static fn() => \OpenWealth\buildWorkloadCounterStore(['workload' => ['storage_path' => 42]], $projectRoot),
                \InvalidArgumentException::class
            );
            $this->assertThrows(
                static fn() => \OpenWealth\buildWorkloadCounterStore(['workload' => 'not-an-array'], $projectRoot),
                \InvalidArgumentException::class
            );

            // Storage inside the public web root is refused.
            $publicStorage = $projectRoot . '/public/work';
            mkdir($publicStorage, 0700, true);
            $this->assertThrows(
                static fn() => \OpenWealth\buildWorkloadCounterStore(['workload' => ['storage_path' => $publicStorage]], $projectRoot),
                \RuntimeException::class
            );

            // Non-private directory modes are refused.
            $loose = $projectRoot . '/storage/loose';
            mkdir($loose, 0700, true);
            chmod($loose, 0755);
            $this->assertThrows(
                static fn() => \OpenWealth\buildWorkloadCounterStore(['workload' => ['storage_path' => $loose]], $projectRoot),
                \RuntimeException::class
            );
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * A minimal fake project root: config/ (without secrets.php unless the
     * test creates one) and public/ so storage-containment checks can run.
     */
    private function fakeProjectRoot(): string
    {
        $root = sys_get_temp_dir() . '/ow_boot_' . bin2hex(random_bytes(6));
        mkdir($root . '/config', 0700, true);
        mkdir($root . '/public', 0755, true);
        $this->tempDirs[] = $root;
        return $root;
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
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /** @return resource */
    private function memoryStream(string $content)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        return $stream;
    }
}
