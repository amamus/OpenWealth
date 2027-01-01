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
 * contains no session IDs, no planning data and no copies of session
 * content. Acquisition is bounded (5 attempts, 10 ms apart, nonblocking
 * flock); failure returns null and callers treat it as explicit SATURATED
 * (retry), never as permission to clean up concurrently. No safety is
 * claimed under arbitrary external mutation of the store.
 */
final class SessionCleanupLock
{
    public const FILENAME = '.cleanup.lock';
    private const ATTEMPTS = 5;
    private const RETRY_MICROSECONDS = 10000;

    /**
     * Acquire the coordination lock, or null when it cannot be acquired
     * within the bounded nonblocking attempts (caller: explicit SATURATED).
     *
     * @return resource|null
     */
    public static function acquire(string $storagePath): mixed
    {
        $path = rtrim($storagePath, '/\\') . '/' . self::FILENAME;
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $handle = @fopen($path, 'c');
            if ($handle === false) {
                return null;
            }
            // Owner-only mode is enforced on every acquisition (this also
            // repairs a mode changed by external action); failure fails closed.
            if (!@chmod($path, 0600)) {
                fclose($handle);
                return null;
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }
            fclose($handle);
            if ($attempt < self::ATTEMPTS - 1) {
                usleep(self::RETRY_MICROSECONDS);
            }
        }
        return null;
    }

    /** @param resource $lock */
    public static function release(mixed $lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
