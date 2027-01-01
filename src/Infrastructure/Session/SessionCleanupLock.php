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
 * refund only unused operations; sleeps and all five initial attempts are
 * charged through the same SessionOperationBudget as validation and cleanup.
 * Expected contention returns "lock"; required I/O failures return distinct
 * io_* reasons. Both release returns are checked and all reasons are retained.
 *
 * ADR-0015 rollback uses one explicitly pre-reserved single attempt with
 * deferred refunds. If that lock or identity cannot be verified, the caller
 * must not unlink and must report UNKNOWN. No safety is claimed under arbitrary
 * external mutation of the store.
 */
final class SessionCleanupLock
{
    public const FILENAME = '.cleanup.lock';
    private const ATTEMPTS = 5;
    private const RETRY_MICROSECONDS = 10000;

    /**
     * @return array{handle: resource|null, reason: ?string, io_failures: int, release_package: ?string}
     */
    public static function acquire(
        string $storagePath,
        SessionOperationBudget $budget,
        ?string $reservedPackage = null,
        bool $singleAttempt = false,
        bool $deferRefunds = false,
    ): array {
        $path = rtrim($storagePath, '/\\') . '/' . self::FILENAME;
        $attempts = $singleAttempt ? 1 : self::ATTEMPTS;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $package = $reservedPackage ?? ('coordination_lock_' . $attempt);
            if ($reservedPackage === null && !$budget->reserve($package, SessionOperationBudget::lockOperations())) {
                return ['handle' => null, 'reason' => 'budget', 'io_failures' => 0, 'release_package' => null];
            }
            if (!$budget->consumeReserved($package, 'lock_attempt') || !$budget->consumeReserved($package, 'open')) {
                return self::abortAttempt($budget, $package, null, 'budget', 0, $deferRefunds);
            }

            $handle = @fopen($path, 'c');
            if ($handle === false) {
                return self::abortAttempt($budget, $package, null, 'io_open', 1, $deferRefunds);
            }
            if (!$budget->consumeReserved($package, 'chmod')) {
                return self::abortAttempt($budget, $package, $handle, 'budget', 0, $deferRefunds);
            }
            // Owner-only mode is enforced on every acquisition; failure fails
            // closed and the reserved close is still attempted and checked.
            if (!@chmod($path, 0600)) {
                return self::abortAttempt($budget, $package, $handle, 'io_chmod', 1, $deferRefunds);
            }
            if (!$budget->consumeReserved($package, 'flock')) {
                return self::abortAttempt($budget, $package, $handle, 'budget', 0, $deferRefunds);
            }
            try {
                $acquired = flock($handle, LOCK_EX | LOCK_NB);
            } catch (\Throwable) {
                return self::abortAttempt($budget, $package, $handle, 'io_flock', 1, $deferRefunds);
            }
            if ($acquired) {
                return [
                    'handle' => $handle,
                    'reason' => null,
                    'io_failures' => 0,
                    'release_package' => $package,
                ];
            }

            // Expected contention is distinct from I/O failure. The attempt's
            // close is consumed; its unused unlock reserve is refunded unless
            // the caller explicitly deferred decision-point refunds.
            $failed = self::abortAttempt($budget, $package, $handle, 'lock', 0, $deferRefunds);
            if ($failed['reason'] !== 'lock') {
                return $failed;
            }
            if ($attempt < $attempts - 1) {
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
        bool $deferRefunds = false,
    ): array {
        if (is_resource($handle) && $budget->consumeReserved($package, 'close')) {
            try {
                $closed = fclose($handle);
            } catch (\Throwable) {
                $closed = false;
            }
            if (!$closed) {
                $ioFailures++;
                if ($reason === 'lock' || $reason === 'budget') {
                    $reason = 'io_close';
                }
            }
        }
        if (!$deferRefunds) {
            $budget->refundUnused($package);
        }
        return ['handle' => null, 'reason' => $reason, 'io_failures' => $ioFailures, 'release_package' => null];
    }

    /**
     * Both release operations are attempted when reserved and both native
     * returns are checked. Every reason is retained so a combined primary and
     * unlock/close fault cannot be collapsed into a false success.
     *
     * @param resource $lock
     * @return array{reason: ?string, reasons: list<string>, io_failures: int}
     */
    public static function release(
        mixed $lock,
        SessionOperationBudget $budget,
        string $package,
        bool $deferRefunds = false,
    ): array {
        $reasons = [];
        $failures = 0;
        if (!$budget->consumeReserved($package, 'unlock')) {
            $reasons[] = 'budget';
        } else {
            try {
                $unlocked = flock($lock, LOCK_UN);
            } catch (\Throwable) {
                $unlocked = false;
            }
            if (!$unlocked) {
                $reasons[] = 'io_unlock';
                $failures++;
            }
        }
        if (!$budget->consumeReserved($package, 'close')) {
            $reasons[] = 'budget';
        } else {
            try {
                $closed = fclose($lock);
            } catch (\Throwable) {
                $closed = false;
            }
            if (!$closed) {
                $reasons[] = 'io_close';
                $failures++;
            }
        }
        if (!$deferRefunds) {
            $budget->refundUnused($package);
        }
        return ['reason' => $reasons[0] ?? null, 'reasons' => $reasons, 'io_failures' => $failures];
    }
}
