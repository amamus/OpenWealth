<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http\Fixtures;

/** Parent-side private-pipe client; raw stdout/stderr is never re-printed. */
final class WorkingStateHarnessClient
{
    /**
     * @param array<string, mixed> $job private stdin job (may contain credentials/canonical input)
     * @return array{message: array<string, mixed>, credentials: array{session_id: ?string, csrf_token: ?string}}
     */
    public static function request(array $job): array
    {
        $harness = __DIR__ . '/working_state_harness.php';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', $harness],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'], 3 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('redacted harness process could not start');
        }

        try {
            $encoded = json_encode($job, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException) {
            proc_terminate($process);
            proc_close($process);
            throw new \RuntimeException('private harness job encoding failed');
        }
        fwrite($pipes[0], $encoded . "\n");
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $private = stream_get_contents($pipes[3]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        fclose($pipes[3]);
        $exit = proc_close($process);
        $stdout = is_string($stdout) ? $stdout : '';
        $stderr = is_string($stderr) ? $stderr : '';
        $private = is_string($private) ? $private : '';
        $category = self::stderrCategory($stderr);
        $metadata = 'exit=' . $exit . ' stdout_bytes=' . strlen($stdout)
            . ' stderr_bytes=' . strlen($stderr) . ' stderr_category=' . $category;

        if ($exit !== 0) {
            throw new \RuntimeException('redacted harness process failure; ' . $metadata);
        }
        if ($stderr !== '') {
            throw new \RuntimeException('redacted harness stderr is forbidden; ' . $metadata);
        }

        try {
            $lines = explode("\n", trim($stdout));
            if (count($lines) !== 1) {
                throw new \InvalidArgumentException('Expected exactly one redacted message');
            }
            $message = WorkingStateHarnessProtocol::decode($lines[0]);
        } catch (\Throwable) {
            throw new \RuntimeException('redacted protocol rejection; ' . $metadata);
        }

        try {
            $credentials = json_decode(trim($private), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($credentials)
                || array_keys($credentials) !== ['session_id', 'csrf_token']
                || (!is_string($credentials['session_id']) && $credentials['session_id'] !== null)
                || (!is_string($credentials['csrf_token']) && $credentials['csrf_token'] !== null)
                || (is_string($credentials['session_id']) && preg_match('/^[A-Za-z0-9,-]{1,128}$/D', $credentials['session_id']) !== 1)
                || (is_string($credentials['csrf_token']) && preg_match('/^[0-9a-f]{64}$/D', $credentials['csrf_token']) !== 1)
            ) {
                throw new \InvalidArgumentException('Invalid private credential channel message');
            }
        } catch (\Throwable) {
            throw new \RuntimeException('private credential channel rejection; ' . $metadata);
        }

        return ['message' => $message, 'credentials' => $credentials];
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
