<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Framework;

final class Runner
{
    /** @param array<int, string> $argv */
    public function run(array $argv): int
    {
        $target = $argv[1] ?? dirname(__DIR__) . '/unit';
        $files = $this->discover($target);
        sort($files);

        $tests = 0;
        $assertions = 0;
        $failures = 0;
        $errors = 0;

        foreach ($files as $file) {
            try {
                $class = $this->classForFile($file);
            } catch (\Throwable $e) {
                $errors++;
                echo "ERROR {$file}: {$e->getMessage()}\n";
                continue;
            }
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
                $instance = new $class();
                try {
                    $instance->$method();
                    $assertions += $instance->getAssertionCount();
                    echo "PASS {$class}::{$method}\n";
                } catch (AssertionFailedException $e) {
                    $assertions += $instance->getAssertionCount();
                    $failures++;
                    echo "FAIL {$class}::{$method}: {$e->getMessage()}\n";
                } catch (\Throwable $e) {
                    $assertions += $instance->getAssertionCount();
                    $errors++;
                    echo "ERROR {$class}::{$method}: " . get_class($e) . ': ' . $e->getMessage() . "\n";
                }
            }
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
