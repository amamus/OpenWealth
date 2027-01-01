<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http\Fixtures;

/**
 * Interactive parent for the separate-process simulation proof. Private jobs
 * and credentials use pipes; stdout is decoded only through the shared schema.
 */
final class WorkingStateInteractiveHarness
{
    /** @var resource|null */
    private $process = null;
    /** @var array<int, resource> */
    private array $pipes = [];

    /** @param array<string, mixed> $job */
    public function start(array $job): void
    {
        if (is_resource($this->process)) {
            throw new \RuntimeException('interactive harness is already running');
        }
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', __DIR__ . '/working_state_harness.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'], 3 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('interactive redacted harness could not start');
        }
        $this->process = $process;
        $this->pipes = $pipes;
        try {
            $encoded = json_encode(
                $job,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            );
        } catch (\JsonException) {
            $this->abort();
            throw new \RuntimeException('interactive private job encoding failed');
        }
        fwrite($this->pipes[0], $encoded . "\n");
        fflush($this->pipes[0]);
    }

    /** @return array<string, mixed> */
    public function readMessage(): array
    {
        $this->assertRunning();
        $line = fgets($this->pipes[1]);
        if (!is_string($line) || $line === '') {
            throw new \RuntimeException('interactive redacted event missing; stderr_category=pending');
        }
        try {
            return WorkingStateHarnessProtocol::decode(trim($line));
        } catch (\Throwable) {
            throw new \RuntimeException(
                'interactive redacted protocol rejection; stdout_bytes=' . strlen($line)
                . ' stderr_category=pending'
            );
        }
    }

    /** @param array<string, mixed> $message */
    public function send(array $message): void
    {
        $this->assertRunning();
        try {
            $encoded = json_encode(
                $message,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            );
        } catch (\JsonException) {
            throw new \RuntimeException('interactive private release encoding failed');
        }
        fwrite($this->pipes[0], $encoded . "\n");
        fflush($this->pipes[0]);
    }

    /**
     * @return array{message: array<string, mixed>, credentials: array{session_id: ?string, csrf_token: ?string}}
     */
    public function finish(): array
    {
        $this->assertRunning();
        fclose($this->pipes[0]);
        $stdout = stream_get_contents($this->pipes[1]);
        $stderr = stream_get_contents($this->pipes[2]);
        $private = stream_get_contents($this->pipes[3]);
        fclose($this->pipes[1]);
        fclose($this->pipes[2]);
        fclose($this->pipes[3]);
        $exit = proc_close($this->process);
        $this->process = null;
        $this->pipes = [];
        $stdout = is_string($stdout) ? $stdout : '';
        $stderr = is_string($stderr) ? $stderr : '';
        $private = is_string($private) ? $private : '';
        $category = self::stderrCategory($stderr);
        $metadata = 'exit=' . $exit . ' stdout_bytes=' . strlen($stdout)
            . ' stderr_bytes=' . strlen($stderr) . ' stderr_category=' . $category;
        if ($exit !== 0 || $stderr !== '') {
            throw new \RuntimeException('interactive redacted harness failure; ' . $metadata);
        }
        try {
            $lines = explode("\n", trim($stdout));
            if (count($lines) !== 1) {
                throw new \InvalidArgumentException('Expected one final redacted result');
            }
            $message = WorkingStateHarnessProtocol::decode($lines[0]);
            $credentials = json_decode(trim($private), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($credentials)
                || array_keys($credentials) !== ['session_id', 'csrf_token']
                || (!is_string($credentials['session_id']) && $credentials['session_id'] !== null)
                || (!is_string($credentials['csrf_token']) && $credentials['csrf_token'] !== null)
                || (is_string($credentials['session_id']) && preg_match('/^[A-Za-z0-9,-]{1,128}$/D', $credentials['session_id']) !== 1)
                || (is_string($credentials['csrf_token']) && preg_match('/^[0-9a-f]{64}$/D', $credentials['csrf_token']) !== 1)
            ) {
                throw new \InvalidArgumentException('Invalid private credentials');
            }
        } catch (\Throwable) {
            throw new \RuntimeException('interactive redacted result rejection; ' . $metadata);
        }
        return ['message' => $message, 'credentials' => $credentials];
    }

    public function isRunning(): bool
    {
        return is_resource($this->process);
    }

    public function abort(): void
    {
        if (!is_resource($this->process)) {
            return;
        }
        proc_terminate($this->process);
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($this->process);
        $this->process = null;
        $this->pipes = [];
    }

    private function assertRunning(): void
    {
        if (!is_resource($this->process)) {
            throw new \RuntimeException('interactive harness is not running');
        }
    }

    private static function stderrCategory(string $stderr): string
    {
        if ($stderr === '') {
            return 'empty';
        }
        if (preg_match('/(PHP )?(Warning|Notice|Deprecated|Fatal error|Parse error)/i', $stderr) === 1) {
            return 'php_diagnostic';
        }
        return 'other';
    }
}
