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

    /** @return resource */
    private function memoryStream(string $content)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        return $stream;
    }
}
