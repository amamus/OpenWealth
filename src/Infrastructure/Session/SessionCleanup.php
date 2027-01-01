<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Bounded, operation-accounted cleanup of expired native session files
 * (M2 Task 1, fix round 3, Important 3 / ADR-0013).
 *
 * Replaces the round-2 per-call examination cap, which could starve an
 * expired tail forever behind a fresh/foreign prefix while reporting
 * successful-looking capped statistics (controller probe: five passes with
 * examined=100/removed=0 and the whole expired tail remaining). The clarified
 * contract (task-1-review-round-3-clarification.md — a persistent cursor with
 * charged O(offset) seek is NOT viable, so no cursor and no seek exist here):
 *
 * - ONE explicit operation budget per pass ($maxWork), derived from
 *   configuration with checked arithmetic (SessionConfig::cleanupMaxWork()).
 * - EVERY operation is charged BEFORE it begins: iterator construction,
 *   rewind, valid() lookahead (including the final unsuccessful read that
 *   proves END), current() entry read, next() advance, stat, open, lock and
 *   unlink. Release operations (close, unlock) are PRE-RESERVED at open/lock
 *   time so handles and locks can always be released without exceeding the
 *   budget; the reserve is refunded when the open/lock itself fails. No seek
 *   is ever performed — every pass starts at the beginning.
 * - Never begin an operation without sufficient remaining budget.
 * - COMPLETE is returned only after END is actually proven (the charged final
 *   unsuccessful valid() read), the deletion cap never bound, AND no required
 *   stat/filemtime/open/unlink/unlock/close operation failed. Expected fresh,
 *   foreign, locked and active-file preservation is not an I/O failure.
 * - Budget/deletion-cap exhaustion or any unresolved required I/O failure
 *   returns SATURATED with truthful reason and telemetry — never successful-
 *   looking capped/zero statistics. Increasing a budget repairs budget
 *   exhaustion only, never a permanent I/O fault.
 * - Iterator construction/iteration faults throw RuntimeException (fail
 *   closed); they never look like a successful cleanup.
 *
 * Callers validate the storage (SessionConfig::validateStorage()) before
 * run(); this service deliberately does not re-validate so iterator faults
 * stay distinguishable from configuration faults.
 *
 * Cost table (work units) — tests assert exact boundaries against it:
 *   iterator construct 1 · rewind 1 · valid() 1 per call (including the final
 *   END-proving read) · current() entry read 1 · next() advance 1 ·
 *   stat (isFile/filemtime) 1 per call · open 1 + close reserve 1 (charged
 *   together, reserve refunded if open fails) · lock 1 + unlock reserve 1
 *   (charged together, reserve refunded if lock fails) · unlink 1.
 *   close/unlock spend their pre-charged reserve (no new charge).
 *   Per-entry totals: dot entry 3 · foreign entry 3 · fresh session file 5 ·
 *   expired session file 11 · locked expired file 8 (unlock reserve refunded;
 *   9 without the refund). Empirically measured on the development host:
 *   empty store 9 · +1 expired unlocked 20 · +1 expired locked 17 (store
 *   overhead 9 = construct 1 + rewind 1 + 2 dots x 3 + final valid 1).
 *   WORK_UNITS_PER_ENTRY = 16 gives headroom over the maximum per-entry
 *   spend (11), so C = cleanup_batch × 16 (checked multiplication).
 */
final class SessionCleanup
{
    public const STATUS_COMPLETE = 'COMPLETE';
    public const STATUS_SATURATED = 'SATURATED';

    /** Headroom per batch unit; the operation budget C = cleanup_batch × this. */
    public const WORK_UNITS_PER_ENTRY = 16;

    private const COST_ITERATOR_CONSTRUCT = 1;
    private const COST_ITERATOR_REWIND = 1;
    private const COST_VALID = 1;
    private const COST_CURRENT = 1;
    private const COST_NEXT = 1;
    private const COST_STAT = 1;
    private const COST_OPEN = 1;
    private const COST_CLOSE_RESERVE = 1;
    private const COST_LOCK = 1;
    private const COST_UNLOCK_RESERVE = 1;
    private const COST_UNLINK = 1;

    public function __construct(private readonly SessionConfig $config)
    {
    }

    /**
     * Run one bounded cleanup pass over the configured store, starting at the
     * beginning (no cursor, no seek). Does NOT start a session and does not
     * validate the storage (callers validate first).
     *
     * @return array{status: string, reason: ?string, examined: int, removed: int, delete_failures: int, io_failures: int, locked: int, end_proven: bool, remaining_work: int, max_work: int}
     */
    public function run(int $maxWork, int $deletionCap): array
    {
        if ($maxWork <= 0 || $deletionCap <= 0) {
            throw new \InvalidArgumentException('cleanup budgets must be positive integers');
        }

        $storagePath = rtrim($this->config->storagePath(), '/\\');
        $threshold = time() - $this->config->absoluteSeconds();

        $remaining = $maxWork;
        $examined = 0;
        $removed = 0;
        $deleteFailures = 0;
        $ioFailures = 0;
        $failureReason = null;
        $locked = 0;
        $endProven = false;

        $result = static function (string $status, ?string $reason) use (&$remaining, &$examined, &$removed, &$deleteFailures, &$ioFailures, &$locked, &$endProven, $maxWork): array {
            return [
                'status' => $status,
                'reason' => $reason,
                'examined' => $examined,
                'removed' => $removed,
                'delete_failures' => $deleteFailures,
                'io_failures' => $ioFailures,
                'locked' => $locked,
                'end_proven' => $endProven,
                'remaining_work' => $remaining,
                'max_work' => $maxWork,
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

        $charge = static function (int $cost) use (&$remaining): bool {
            if ($remaining < $cost) {
                return false; // never begin an operation without sufficient budget
            }
            $remaining -= $cost;
            return true;
        };

        try {
            if (!$charge(self::COST_ITERATOR_CONSTRUCT)) {
                return $saturated('budget');
            }
            $iterator = new \DirectoryIterator($storagePath);
            if (!$charge(self::COST_ITERATOR_REWIND)) {
                return $saturated('budget');
            }
            $iterator->rewind();

            while (true) {
                // Charged lookahead — including the final unsuccessful read
                // that proves END.
                if (!$charge(self::COST_VALID)) {
                    return $saturated('budget');
                }
                if (!$iterator->valid()) {
                    $endProven = true;
                    break;
                }
                if (!$charge(self::COST_CURRENT)) {
                    return $saturated('budget');
                }
                $name = $iterator->getFilename();
                $isDot = $iterator->isDot();

                if (!$isDot) {
                    $examined++;
                    if (str_starts_with($name, 'sess_')) {
                        // Session-shaped entry: stat work is charged before it.
                        if (!$charge(self::COST_STAT)) {
                            return $saturated('budget');
                        }
                        if ($iterator->isFile()) {
                            $file = $iterator->getPathname();
                            if (!$charge(self::COST_STAT)) {
                                return $saturated('budget');
                            }
                            clearstatcache(true, $file);
                            $mtime = @filemtime($file);
                            if ($mtime === false) {
                                $recordIoFailure('io_filemtime');
                            } elseif ($mtime < $threshold) {
                                // Expired candidate: the deletion cap is checked
                                // BEFORE any deletion work begins; exhaustion
                                // before proven END is explicit SATURATED.
                                if ($removed >= $deletionCap) {
                                    return $saturated('deletion_cap');
                                }
                                // Open with the close reserve pre-charged so the
                                // handle can always be released within budget.
                                if (!$charge(self::COST_OPEN + self::COST_CLOSE_RESERVE)) {
                                    return $saturated('budget');
                                }
                                $handle = @fopen($file, 'r');
                                if ($handle === false) {
                                    $remaining += self::COST_CLOSE_RESERVE; // refund unused reserve
                                    $recordIoFailure('io_open');
                                } else {
                                    // Lock with the unlock reserve pre-charged.
                                    if (!$charge(self::COST_LOCK + self::COST_UNLOCK_RESERVE)) {
                                        $releaseFile($handle, false); // spends the close reserve
                                        return $saturated($failureReason ?? 'budget');
                                    }
                                    if (!flock($handle, LOCK_EX | LOCK_NB)) {
                                        // Locked by an in-flight request: expected
                                        // preservation, NOT an I/O failure.
                                        $remaining += self::COST_UNLOCK_RESERVE; // refund unused reserve
                                        $locked++;
                                        $releaseFile($handle, false); // spends the close reserve
                                    } else {
                                        // Recheck under the lock.
                                        if (!$charge(self::COST_STAT)) {
                                            $releaseFile($handle, true);
                                            return $saturated($failureReason ?? 'budget');
                                        }
                                        clearstatcache(true, $file);
                                        $mtime2 = @filemtime($file);
                                        if ($mtime2 === false) {
                                            $recordIoFailure('io_filemtime');
                                        } elseif ($mtime2 < $threshold) {
                                            if (!$charge(self::COST_UNLINK)) {
                                                $releaseFile($handle, true);
                                                return $saturated($failureReason ?? 'budget');
                                            }
                                            if (@unlink($file)) {
                                                $removed++;
                                            } else {
                                                // A failed deletion is never counted
                                                // as removed and always prevents COMPLETE.
                                                $deleteFailures++;
                                                $recordIoFailure('io_unlink');
                                            }
                                        }
                                        $releaseFile($handle, true); // spends both reserves
                                    }
                                }
                            }
                        }
                    }
                }

                // Charged advance — every traversed entry, dots included.
                if (!$charge(self::COST_NEXT)) {
                    return $saturated('budget');
                }
                $iterator->next();
            }
        } catch (\UnexpectedValueException | \RuntimeException $e) {
            // Iterator/concurrency faults fail closed: they must never look
            // like a successful cleanup with zeroed statistics (Minor 4b).
            throw new \RuntimeException('session cleanup iterator fault; failing closed', 0, $e);
        }

        // END alone is insufficient: every required operation must also have
        // succeeded. Expected locked/active preservation never increments the
        // I/O failure count and remains compatible with COMPLETE.
        if ($failureReason !== null) {
            return $saturated($failureReason);
        }
        return $result(self::STATUS_COMPLETE, null);
    }
}
