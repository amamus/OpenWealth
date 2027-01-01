<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Bounded nonblocking same-store coordination lock for the cleanup →
 * session_start transition, shared by online middleware and recovery CLI.
 *
 * The EMPTY owner-only 0600 .cleanup.lock file contains no session IDs or
 * planning data. Every attempt reserves attempt/open/chmod/flock plus the
 * close/unlock release package BEFORE fopen() side effects. Failed attempts
 * refund only unused operations; sleeps and all five attempts are charged
 * through the same SessionOperationBudget as validation and cleanup.
 * Expected contention returns "lock"; required I/O failures return distinct
 * io_* reasons. Both release returns are checked. No safety is claimed under
 * arbitrary external mutation of the store.
 */
final class SessionCleanupLock
{
    public const FILENAME = '.cleanup.lock';
    private const ATTEMPTS = 5;
    private const RETRY_MICROSECONDS = 10000;

    /**
     * @return array{handle: resource|null, reason: ?string, io_failures: int, release_package: ?string}
     */
    public static function acquire(string $storagePath, SessionOperationBudget $budget): array
    {
        $path = rtrim($storagePath, '/\\') . '/' . self::FILENAME;
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $package = 'coordination_lock_' . $attempt;
            if (!$budget->reserve($package, SessionOperationBudget::lockOperations())) {
                return ['handle' => null, 'reason' => 'budget', 'io_failures' => 0, 'release_package' => null];
            }
            if (!$budget->consumeReserved($package, 'lock_attempt') || !$budget->consumeReserved($package, 'open')) {
                return self::abortAttempt($budget, $package);
            }

            $handle = @fopen($path, 'c');
            if ($handle === false) {
                return self::abortAttempt($budget, $package, null, 'io_open', 1);
            }
            if (!$budget->consumeReserved($package, 'chmod')) {
                return self::abortAttempt($budget, $package, $handle);
            }
            // Owner-only mode is enforced on every acquisition; failure fails
            // closed and the reserved close is still attempted and checked.
            if (!@chmod($path, 0600)) {
                return self::abortAttempt($budget, $package, $handle, 'io_chmod', 1);
            }
            if (!$budget->consumeReserved($package, 'flock')) {
                return self::abortAttempt($budget, $package, $handle);
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return [
                    'handle' => $handle,
                    'reason' => null,
                    'io_failures' => 0,
                    'release_package' => $package,
                ];
            }

            // Expected contention is distinct from I/O failure. The attempt's
            // close is consumed; its unused unlock reserve is refunded.
            $failed = self::abortAttempt($budget, $package, $handle, 'lock');
            if ($failed['reason'] !== 'lock') {
                return $failed;
            }
            if ($attempt < self::ATTEMPTS - 1) {
                if (!$budget->charge('sleep')) {
                    return ['handle' => null, 'reason' => 'budget', 'io_failures' => 0, 'release_package' => null];
                }
                usleep(self::RETRY_MICROSECONDS);
            }
        }
        return ['handle' => null, 'reason' => 'lock', 'io_failures' => 0, 'release_package' => null];
    }

    /**
     * @param resource|null $handle
     * @return array{handle: null, reason: string, io_failures: int, release_package: null}
     */
    private static function abortAttempt(
        SessionOperationBudget $budget,
        string $package,
        mixed $handle = null,
        string $reason = 'budget',
        int $ioFailures = 0,
    ): array {
        if (is_resource($handle) && $budget->consumeReserved($package, 'close')) {
            if (!fclose($handle)) {
                $ioFailures++;
                if ($reason === 'lock' || $reason === 'budget') {
                    $reason = 'io_close';
                }
            }
        }
        $budget->refundUnused($package);
        return ['handle' => null, 'reason' => $reason, 'io_failures' => $ioFailures, 'release_package' => null];
    }

    /**
     * Both release operations are attempted when reserved and both native
     * returns are checked. Release spends the pre-charged reserves.
     *
     * @param resource $lock
     * @return array{reason: ?string, io_failures: int}
     */
    public static function release(mixed $lock, SessionOperationBudget $budget, string $package): array
    {
        $reason = null;
        $failures = 0;
        if (!$budget->consumeReserved($package, 'unlock')) {
            $reason = 'budget';
        } elseif (!flock($lock, LOCK_UN)) {
            $reason = 'io_unlock';
            $failures++;
        }
        if (!$budget->consumeReserved($package, 'close')) {
            $reason ??= 'budget';
        } elseif (!fclose($lock)) {
            $reason ??= 'io_close';
            $failures++;
        }
        $budget->refundUnused($package);
        return ['reason' => $reason, 'io_failures' => $failures];
    }
}
