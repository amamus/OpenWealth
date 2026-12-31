<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Framework;

final class Runner
{
    /**
     * Default discovery target: the tests/ root, so `php bin/test` always runs
     * the FULL suite (tests/unit + tests/integration + any future *Test.php
     * under tests/). Focused runs pass an explicit file/dir as argv[1].
     * (Amended per review ruling 6 — see docs/architecture-decisions.md,
     * "Review rulings log": the original default tests/unit silently
     * excluded tests/integration.)
     */
    public static function defaultTarget(): string
    {
        return dirname(__DIR__);
    }

    /** @param array<int, string> $argv */
    public function run(array $argv): int
    {
        $args = array_slice($argv, 1);
        $allowEmpty = in_array('--allow-empty', $args, true);
        $targets = array_values(array_diff($args, ['--allow-empty']));
        if (count($targets) > 1) {
            echo "ERROR Expected at most one test target\n";
            return 1;
        }
        $target = $targets[0] ?? self::defaultTarget();

        try {
            $files = $this->discover($target);
        } catch (\Throwable $e) {
            // Amendment per review ruling 7 (see docs/architecture-decisions.md,
            // "Review rulings log"): a bad target exits 1 with an ERROR
            // line instead of an uncaught fatal (exit 255).
            echo "ERROR {$e->getMessage()}\n";
            return 1;
        }
        sort($files);

        $tests = 0;
        $assertions = 0;
        $failures = 0;
        $errors = 0;

        foreach ($files as $file) {
            try {
                $class = $this->classForFile($file);
                if (!class_exists($class)) {
                    $errors++;
                    echo "ERROR {$file}: class {$class} not found\n";
                    continue;
                }
                foreach (get_class_methods($class) as $method) {
                    if (!str_starts_with($method, 'test')) {
                        continue;
                    }
                    $tests++;
                    $instance = null;
                    try {
                        $instance = new $class();
                        $instance->$method();
                        $assertions += $instance->getAssertionCount();
                        echo "PASS {$class}::{$method}\n";
                    } catch (AssertionFailedException $e) {
                        $assertions += $instance?->getAssertionCount() ?? 0;
                        $failures++;
                        echo "FAIL {$class}::{$method}: {$e->getMessage()}\n";
                    } catch (\Throwable $e) {
                        $assertions += $instance?->getAssertionCount() ?? 0;
                        $errors++;
                        echo "ERROR {$class}::{$method}: " . get_class($e) . ': ' . $e->getMessage() . "\n";
                    }
                }
            } catch (\Throwable $e) {
                // Amendment per review ruling 7 (see docs/architecture-decisions.md,
                // "Review rulings log"): load/parse errors in one file
                // (e.g. a ParseError from the autoloader's require) are reported
                // as a per-file ERROR and never abort the whole run.
                $errors++;
                echo "ERROR {$file}: " . get_class($e) . ': ' . $e->getMessage() . "\n";
            }
        }

        if ($tests === 0 && $errors === 0 && !$allowEmpty) {
            $errors++;
            echo "ERROR No executable tests discovered\n";
        }

        echo "Tests: {$tests}, Assertions: {$assertions}, Failures: {$failures}, Errors: {$errors}\n";
        return ($failures + $errors) > 0 ? 1 : 0;
    }

    /** @return list<string> */
    private function discover(string $target): array
    {
        if (is_file($target)) {
            return [$target];
        }
        if (!is_dir($target)) {
            throw new \RuntimeException("Test target not found: {$target}");
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }

    private function classForFile(string $file): string
    {
        $root = realpath(dirname(__DIR__));
        $real = realpath($file);
        if ($root === false || $real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException("Test file {$file} is outside the tests/ directory");
        }
        $relative = substr($real, strlen($root) + 1, -4); // strip tests/ prefix and .php
        $segments = explode(DIRECTORY_SEPARATOR, $relative);
        $first = array_shift($segments);
        $map = ['unit' => 'Unit', 'integration' => 'Integration', 'framework' => 'Framework'];
        $namespace = 'OpenWealth\\Tests\\' . ($map[$first] ?? ucfirst($first));
        return $namespace . '\\' . implode('\\', $segments);
    }
}
