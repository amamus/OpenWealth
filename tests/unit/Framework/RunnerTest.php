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

    public function testDefaultTargetIsTestsRoot(): void
    {
        // Guards review ruling 6 (see docs/architecture-decisions.md, "Review
        // rulings log"): `php bin/test` with no argument must discover the
        // whole tests/ tree (unit + integration), never just tests/unit.
        $this->assertSame(realpath(dirname(__DIR__, 2)), realpath(Runner::defaultTarget()));
        $this->assertSame('tests', basename(Runner::defaultTarget()));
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
