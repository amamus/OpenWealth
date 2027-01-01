<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Bounded nonblocking same-store coordination lock for the cleanup →
 * session_start transition (M2 Task 1, fix round 3 — Risk A / ADR-0013),
 * shared by the online pre-session boundary stage
 * (SessionBoundaryMiddleware) and the operator recovery CLI
 * (bin/cleanup-sessions) so both use the SAME coordination implementation.
 *
 * The lock file lives inside the already approved private session store, is
 * forced to owner-only 0600 on every acquisition and stays EMPTY — it
 * contains no session IDs, no planning data, no copies of session content.
 * Acquisition is bounded (5 attempts, 10 ms apart, nonblocking flock).
 * Expected lock contention returns reason "lock"; failed required I/O returns
 * a distinct io_* reason and a truthful failure count. No safety is claimed
 * under arbitrary external mutation of the store.
 */
final class SessionCleanupLock
{
    public const FILENAME = '.cleanup.lock';
    private const ATTEMPTS = 5;
    private const RETRY_MICROSECONDS = 10000;

    /**
     * Acquire the coordination lock within the bounded nonblocking attempts.
     *
     * @return array{handle: resource|null, reason: ?string, io_failures: int}
     */
    public static function acquire(string $storagePath): array
    {
        $path = rtrim($storagePath, '/\\') . '/' . self::FILENAME;
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $handle = @fopen($path, 'c');
            if ($handle === false) {
                return ['handle' => null, 'reason' => 'io_open', 'io_failures' => 1];
            }
            // Owner-only mode is enforced on every acquisition (this also
            // repairs a mode changed by external action); failure fails closed.
            if (!@chmod($path, 0600)) {
                $closeFailed = !fclose($handle);
                return [
                    'handle' => null,
                    'reason' => 'io_chmod',
                    'io_failures' => $closeFailed ? 2 : 1,
                ];
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return ['handle' => $handle, 'reason' => null, 'io_failures' => 0];
            }
            if (!fclose($handle)) {
                return ['handle' => null, 'reason' => 'io_close', 'io_failures' => 1];
            }
            if ($attempt < self::ATTEMPTS - 1) {
                usleep(self::RETRY_MICROSECONDS);
            }
        }
        return ['handle' => null, 'reason' => 'lock', 'io_failures' => 0];
    }

    /**
     * Both release operations are attempted and both returns are checked.
     *
     * @param resource $lock
     * @return array{reason: ?string, io_failures: int}
     */
    public static function release(mixed $lock): array
    {
        $reason = null;
        $failures = 0;
        if (!flock($lock, LOCK_UN)) {
            $reason = 'io_unlock';
            $failures++;
        }
        if (!fclose($lock)) {
            $reason ??= 'io_close';
            $failures++;
        }
        return ['reason' => $reason, 'io_failures' => $failures];
    }
}
