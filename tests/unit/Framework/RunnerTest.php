<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Framework;

use OpenWealth\Tests\Framework\Runner;
use OpenWealth\Tests\Framework\TestCase;

final class RunnerTest extends TestCase
{
    public function testMissingTargetReturnsExitOneWithError(): void
    {
        [$exitCode, $output] = $this->runRunner(['bin/test', 'tests/does-not-exist']);
        $this->assertSame(1, $exitCode);
        $this->assertTrue(str_contains($output, 'ERROR'), 'missing target must print an ERROR line');
    }

    public function testParseErrorInOneFileDoesNotAbortTheRun(): void
    {
        $dir = __DIR__ . '/TemporaryBroken';
        mkdir($dir);
        file_put_contents($dir . '/BrokenTest.php', "<?php\nthis is not valid php;\n");
        file_put_contents($dir . '/ValidTest.php', '<?php
declare(strict_types=1);
namespace OpenWealth\\Tests\\Unit\\Framework\\TemporaryBroken;
use OpenWealth\\Tests\\Framework\TestCase;
final class ValidTest extends TestCase
{
    public function testPasses(): void
    {
        $this->assertSame(1, 1);
    }
}
');
        // Cleanup even if the test fatals mid-way, so a leftover broken file
        // can never poison a later full-suite discovery.
        register_shutdown_function(static function () use ($dir): void {
            foreach (['BrokenTest.php', 'ValidTest.php'] as $f) {
                if (is_file($dir . '/' . $f)) {
                    unlink($dir . '/' . $f);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        });

        try {
            [$exitCode, $output] = $this->runRunner(['bin/test', $dir]);
            $this->assertSame(1, $exitCode);
            $this->assertTrue(str_contains($output, 'ERROR'), 'broken file must be reported as ERROR');
            $this->assertTrue(str_contains($output, 'PASS'), 'valid sibling test must still run and pass');
            $this->assertTrue(str_contains($output, 'Tests: 1'), 'summary must be printed (only the loadable class counts as a test)');
            $this->assertTrue(str_contains($output, 'Errors: 1'), 'the broken file counts as exactly one error');
        } finally {
            unlink($dir . '/BrokenTest.php');
            unlink($dir . '/ValidTest.php');
            rmdir($dir);
        }
    }

    public function testFailPathReportsFailAndContinuesWithExitOne(): void
    {
        $dir = __DIR__ . '/TemporaryFail';
        // One guarded cleanup closure, registered before anything is created
        // and also invoked from finally, so no setup throwable or partial
        // write can leave discoverable *Test.php fixtures behind to poison a
        // later full-suite discovery. The is_file/is_dir guards make calling
        // it twice (finally + shutdown backstop) safe.
        $cleanup = static function () use ($dir): void {
            foreach (['DeliberateFailureTest.php', 'PassingSiblingTest.php'] as $f) {
                if (is_file($dir . '/' . $f)) {
                    unlink($dir . '/' . $f);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        };
        register_shutdown_function($cleanup);

        try {
            mkdir($dir);
            $deliberateFailure = <<<'PHP'
<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Framework\TemporaryFail;

use OpenWealth\Tests\Framework\TestCase;

final class DeliberateFailureTest extends TestCase
{
    public function testDeliberateFailure(): void
    {
        $this->assertSame(1, 2, 'deliberate meta-test failure');
    }
}
PHP;
            $passingSibling = <<<'PHP'
<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Framework\TemporaryFail;

use OpenWealth\Tests\Framework\TestCase;

final class PassingSiblingTest extends TestCase
{
    public function testPassingSibling(): void
    {
        $this->assertSame(1, 1);
    }
}
PHP;
            file_put_contents($dir . '/DeliberateFailureTest.php', $deliberateFailure);
            file_put_contents($dir . '/PassingSiblingTest.php', $passingSibling);

            [$exitCode, $output] = $this->runRunner(['bin/test', $dir]);
            $this->assertSame(1, $exitCode);
            $this->assertTrue(
                str_contains($output, 'FAIL OpenWealth\\Tests\\Unit\\Framework\\TemporaryFail\\DeliberateFailureTest::testDeliberateFailure: deliberate meta-test failure'),
                'deliberate failure must be reported as FAIL with its assertion message'
            );
            $this->assertTrue(
                str_contains($output, 'PASS OpenWealth\\Tests\\Unit\\Framework\\TemporaryFail\\PassingSiblingTest::testPassingSibling'),
                'runner must continue past the failure and report the passing sibling as PASS'
            );
            $this->assertTrue(
                strpos($output, 'FAIL') < strpos($output, 'PASS'),
                'FAIL must be reported before the sibling PASS, proving the run continued'
            );
            $this->assertTrue(
                str_contains($output, 'Tests: 2, Assertions: 2, Failures: 1, Errors: 0'),
                'isolated fixture summary must report the exact counts'
            );
        } finally {
            $cleanup();
        }
    }

    public function testDefaultTargetIsTestsRoot(): void
    {
        // Guards review ruling 6 (see docs/architecture-decisions.md, "Review
        // rulings log"): `php bin/test` with no argument must discover the
        // whole tests/ tree (unit + integration), never just tests/unit.
        $this->assertSame(realpath(dirname(__DIR__, 2)), realpath(Runner::defaultTarget()));
        $this->assertSame('tests', basename(Runner::defaultTarget()));
    }

    public function testEmptyDiscoveryRequiresExplicitPermission(): void
    {
        $dir = dirname(__DIR__, 2) . '/fixtures';
        [$exit, $output] = $this->runRunner(['bin/test', $dir]);
        $this->assertSame(1, $exit);
        $this->assertTrue(str_contains($output, 'ERROR'));
        $this->assertSame(0, $this->runRunner(['bin/test', '--allow-empty', $dir])[0]);
        $this->assertSame(1, $this->runRunner(['bin/test', $dir . '/missing', '--allow-empty'])[0]);
    }

    public function testFloatNearRejectsInvalidComparisons(): void
    {
        foreach ([NAN, INF, -INF] as $bad) {
            foreach ([[$bad, 1., 0.], [1., $bad, 0.], [1., 1., $bad]] as $args) {
                $this->assertThrows(fn() => $this->assertFloatNear(...$args), \OpenWealth\Tests\Framework\AssertionFailedException::class);
            }
        }
        $this->assertThrows(fn() => $this->assertFloatNear(1., 1., -1.), \OpenWealth\Tests\Framework\AssertionFailedException::class);
        $this->assertFloatNear(1., 1., 0.);
    }

    /** @return array{0: int, 1: string} */
    private function runRunner(array $argv): array
    {
        ob_start();
        try {
            $exitCode = (new Runner())->run($argv);
            $output = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return [$exitCode, $output === false ? '' : $output];
    }
}
