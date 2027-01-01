<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Bounded, operation-accounted cleanup of expired native session files
 * (M2 Task 1, fix rounds 3–5 / ADR-0013–0015).
 *
 * Every pass starts at the beginning: no cursor and no seek. EVERY iterator,
 * stat/cache, open, lock, unlink and release operation is charged through
 * SessionOperationBudget BEFORE it begins. Close/unlock reserves are
 * pre-charged at open/lock and refunded only when the open/lock itself fails.
 * Online and CLI callers use runWithBudget() so validation, coordination,
 * cleanup, apply/start (online only), identity/maximum-rollback (online only)
 * and releases share ONE C. run() remains a direct-service wrapper for isolated
 * legacy tests only; Tasks 4/8 MUST NOT use it for admitted flows.
 *
 * COMPLETE requires ALL of: charged final unsuccessful valid() read proving
 * END, deletion cap never bound, and zero unresolved required
 * stat/filemtime/open/unlink/unlock/close failures. Expected fresh, foreign,
 * locked and active-file preservation is distinct from I/O failure. Any
 * budget/deletion-cap exhaustion or required I/O failure returns SATURATED
 * with truthful reason/telemetry. Increasing a budget repairs budget
 * exhaustion only, never a permanent I/O fault.
 *
 * Shared cost table: SessionOperationBudget. Direct cleanup reference costs:
 *   empty store 9; +1 foreign file 12; +1 fresh session file 15;
 *   +1 expired unlocked file 22; +1 expired locked file 18.
 * Per-entry totals: dot/foreign 3; fresh session 6; expired unlocked 13;
 * expired locked 9 (unlock reserve refunded; 10 without). The two
 * clearstatcache calls on the expired unlocked path are charged explicitly;
 * the locked path fails before the under-lock recheck and has only one.
 * WORK_UNITS_PER_BATCH = 16 gives headroom over the maximum 13-unit entry.
 */
final class SessionCleanup
{
    public const STATUS_COMPLETE = 'COMPLETE';
    public const STATUS_SATURATED = 'SATURATED';

    public function __construct(private readonly SessionConfig $config)
    {
    }

    /**
     * Direct-service compatibility wrapper for isolated legacy tests only.
     * Tasks 4/8 MUST NOT use this wrapper for admitted flows: online/CLI
     * composition passes the existing shared budget to runWithBudget().
     *
     * @return array{status: string, reason: ?string, examined: int, removed: int, delete_failures: int, io_failures: int, locked: int, end_proven: bool, remaining_work: int, max_work: int}
     */
    public function run(int $maxWork, int $deletionCap): array
    {
        return $this->runWithBudget(new SessionOperationBudget($maxWork), $deletionCap);
    }

    /**
     * Run one bounded cleanup pass within the caller's shared end-to-end
     * budget. Does NOT start a session or re-validate storage.
     *
     * @return array{status: string, reason: ?string, examined: int, removed: int, delete_failures: int, io_failures: int, locked: int, end_proven: bool, remaining_work: int, max_work: int}
     */
    public function runWithBudget(SessionOperationBudget $budget, int $deletionCap): array
    {
        if ($deletionCap <= 0) {
            throw new \InvalidArgumentException('cleanup deletion cap must be a positive integer');
        }

        $storagePath = rtrim($this->config->storagePath(), '/\\');
        $threshold = time() - $this->config->absoluteSeconds();

        $examined = 0;
        $removed = 0;
        $deleteFailures = 0;
        $ioFailures = 0;
        $failureReason = null;
        $locked = 0;
        $endProven = false;

        $result = static function (string $status, ?string $reason) use ($budget, &$examined, &$removed, &$deleteFailures, &$ioFailures, &$locked, &$endProven): array {
            return [
                'status' => $status,
                'reason' => $reason,
                'examined' => $examined,
                'removed' => $removed,
                'delete_failures' => $deleteFailures,
                'io_failures' => $ioFailures,
                'locked' => $locked,
                'end_proven' => $endProven,
                'remaining_work' => $budget->remainingWork(),
                'max_work' => $budget->maxWork(),
            ];
        };
        $saturated = static fn (string $reason): array => $result(self::STATUS_SATURATED, $reason);
        $recordIoFailure = static function (string $reason) use (&$ioFailures, &$failureReason): void {
            $ioFailures++;
            if ($failureReason === null) {
                $failureReason = $reason;
            }
        };
        $releaseFile = static function (mixed $handle, bool $locked) use ($recordIoFailure): void {
            if ($locked && !flock($handle, LOCK_UN)) {
                $recordIoFailure('io_unlock');
            }
            if (!fclose($handle)) {
                $recordIoFailure('io_close');
            }
        };
        $charge = static fn (string $operation): bool => $budget->charge($operation);

        try {
            if (!$charge('iterator_construct')) {
                return $saturated('budget');
            }
            $iterator = new \DirectoryIterator($storagePath);
            if (!$charge('iterator_rewind')) {
                return $saturated('budget');
            }
            $iterator->rewind();

            while (true) {
                // Charged lookahead — including the final unsuccessful read
                // that proves END.
                if (!$charge('valid')) {
                    return $saturated('budget');
                }
                if (!$iterator->valid()) {
                    $endProven = true;
                    break;
                }
                if (!$charge('current')) {
                    return $saturated('budget');
                }
                $name = $iterator->getFilename();
                $isDot = $iterator->isDot();

                if (!$isDot) {
                    $examined++;
                    if (str_starts_with($name, 'sess_')) {
                        if (!$charge('stat')) {
                            return $saturated('budget');
                        }
                        $file = $iterator->getPathname();
                        $stat = @stat($file);
                        if ($stat === false || !isset($stat['mode']) || !is_int($stat['mode'])) {
                            $recordIoFailure('io_stat');
                        } elseif (($stat['mode'] & 0170000) === 0100000) {
                            if (!$charge('clearstatcache')) {
                                return $saturated('budget');
                            }
                            clearstatcache(true, $file);
                            if (!$charge('stat')) {
                                return $saturated('budget');
                            }
                            $mtime = @filemtime($file);
                            if ($mtime === false) {
                                $recordIoFailure('io_filemtime');
                            } elseif ($mtime < $threshold) {
                                // Expired candidate: the deletion cap is checked
                                // BEFORE any deletion work begins.
                                if ($removed >= $deletionCap) {
                                    return $saturated('deletion_cap');
                                }
                                // Open with the close reserve pre-charged so the
                                // handle can always be released within budget.
                                if (!$budget->chargePackage(['open', 'close'])) {
                                    return $saturated('budget');
                                }
                                $handle = @fopen($file, 'r');
                                if ($handle === false) {
                                    $budget->refund('close');
                                    $recordIoFailure('io_open');
                                } else {
                                    // Lock with the unlock reserve pre-charged.
                                    if (!$budget->chargePackage(['lock', 'unlock'])) {
                                        $releaseFile($handle, false);
                                        return $saturated($failureReason ?? 'budget');
                                    }
                                    if (!flock($handle, LOCK_EX | LOCK_NB)) {
                                        // Expected locked/active preservation,
                                        // NOT an I/O failure.
                                        $budget->refund('unlock');
                                        $locked++;
                                        $releaseFile($handle, false);
                                    } else {
                                        // Recheck under the lock, including its
                                        // own cache-clear and stat charges.
                                        if (!$charge('clearstatcache')) {
                                            $releaseFile($handle, true);
                                            return $saturated($failureReason ?? 'budget');
                                        }
                                        clearstatcache(true, $file);
                                        if (!$charge('stat')) {
                                            $releaseFile($handle, true);
                                            return $saturated($failureReason ?? 'budget');
                                        }
                                        $mtime2 = @filemtime($file);
                                        if ($mtime2 === false) {
                                            $recordIoFailure('io_filemtime');
                                        } elseif ($mtime2 < $threshold) {
                                            if (!$charge('unlink')) {
                                                $releaseFile($handle, true);
                                                return $saturated($failureReason ?? 'budget');
                                            }
                                            if (@unlink($file)) {
                                                $removed++;
                                            } else {
                                                $deleteFailures++;
                                                $recordIoFailure('io_unlink');
                                            }
                                        }
                                        $releaseFile($handle, true);
                                    }
                                }
                            }
                        }
                    }
                }

                // Charged advance — every traversed entry, dots included.
                if (!$charge('next')) {
                    return $saturated('budget');
                }
                $iterator->next();
            }
        } catch (\UnexpectedValueException | \RuntimeException $e) {
            // Iterator/concurrency faults fail closed and never look like
            // successful cleanup with zeroed statistics.
            throw new \RuntimeException('session cleanup iterator fault; failing closed', 0, $e);
        }

        // END alone is insufficient: every required operation must also have
        // succeeded. Expected locked/active preservation remains distinct.
        if ($failureReason !== null) {
            return $saturated($failureReason);
        }
        return $result(self::STATUS_COMPLETE, null);
    }
}
