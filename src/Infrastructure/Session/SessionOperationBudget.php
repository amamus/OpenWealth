<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * ONE shared end-to-end operation budget for post-admission pre-session work
 * (M2 Task 1 fix rounds 4–5 / ADR-0014 and ADR-0015).
 *
 * Work units are a documented accounting model, not a claim of universal
 * conservativeness or hardware-level measurement. Every storage/iterator/
 * coordination/ini operation listed here is charged before it begins. Pure
 * arithmetic and string comparisons are not separately metered. PHP's native
 * session_start internals cannot be itemized portably, so SESSION_START_RESERVE
 * is a documented reserve rather than an exact measurement. Native abort/expiry
 * and hash_file I/O are likewise not universally measured; SESSION_ABORT_RESERVE
 * and the identity charges are accounting conventions, not hardware proof.
 *
 * Successful-path fixed costs (each listed operation costs one unless noted):
 *   validation = 11 (clearstatcache, 2 realpath, 2 is_link, is_dir,
 *     fileperms, runtime uid, fileowner, is_writable, ini_get)
 *   coordination acquire + release reserves = 6 (attempt, open, close,
 *     unlock, chmod, flock)
 *   apply/start = 104 (revalidation 11 + session_status 1 + ini/read-back 28
 *     + native session_start reserve 64)
 *   presented/post-start/rollback identity maximum = 20
 *   native rollback maximum = 19 (session_abort reserve 16 + headers_sent +
 *     setcookie + unlink)
 *   single-attempt rollback coordination lock = 6
 *   online fixed = 166; CLI fixed (no apply/start/identity/rollback) = 17.
 *
 * Reserves deduct unavailable work BEFORE side effects. consumeReserved()
 * spends an earmarked operation without charging it twice; refundUnused()
 * returns only operations that were never attempted. Telemetry is captured
 * at the saturation/completion decision before any outer unused-reserve
 * refund, so remaining_work truthfully describes the decision point.
 * ADR-0015 enlarges the online reserve for identity classification and
 * preservation-aware rollback; CLI never starts a session and is unchanged.
 */
final class SessionOperationBudget
{
    public const WORK_UNITS_PER_BATCH = 16;
    public const SESSION_START_RESERVE = 64;
    public const SESSION_ABORT_RESERVE = 16;
    public const PACKAGE_IDENTITY = 'identity';
    public const PACKAGE_ROLLBACK = 'rollback';
    public const PACKAGE_ROLLBACK_LOCK = 'rollback_lock';

    private const OPERATION_COSTS = [
        'iterator_construct' => 1,
        'iterator_rewind' => 1,
        'valid' => 1,
        'current' => 1,
        'next' => 1,
        'stat' => 1,
        'open' => 1,
        'close' => 1,
        'lock' => 1,
        'unlock' => 1,
        'unlink' => 1,
        'clearstatcache' => 1,
        'realpath' => 1,
        'is_link' => 1,
        'is_dir' => 1,
        'is_file' => 1,
        'fileperms' => 1,
        'file_get_contents' => 1,
        'runtime_uid' => 1,
        'fileowner' => 1,
        'is_writable' => 1,
        'hash_file' => 1,
        'ini_get' => 1,
        'ini_set' => 1,
        'session_status' => 1,
        'session_id' => 1,
        'session_name' => 1,
        'session_get_cookie_params' => 1,
        'session_start_reserve' => self::SESSION_START_RESERVE,
        'session_abort_reserve' => self::SESSION_ABORT_RESERVE,
        'headers_sent' => 1,
        'setcookie' => 1,
        'lock_attempt' => 1,
        'chmod' => 1,
        'flock' => 1,
        'sleep' => 1,
    ];

    private int $remaining;

    /** @var array<string, array<string, int>> package => operation => count */
    private array $reserves = [];

    public function __construct(private readonly int $maxWork)
    {
        if ($maxWork <= 0) {
            throw new \InvalidArgumentException('operation budget must be a positive integer');
        }
        $this->remaining = $maxWork;
    }

    public function maxWork(): int
    {
        return $this->maxWork;
    }

    public function remainingWork(): int
    {
        return $this->remaining;
    }

    public static function cost(string $operation): int
    {
        $cost = self::OPERATION_COSTS[$operation] ?? null;
        if ($cost === null) {
            throw new \InvalidArgumentException('unknown session operation cost: ' . $operation);
        }
        return $cost;
    }

    /** @param list<string> $operations */
    public static function costOf(array $operations): int
    {
        $cost = 0;
        foreach ($operations as $operation) {
            $cost += self::cost($operation);
        }
        return $cost;
    }

    public function charge(string $operation): bool
    {
        $cost = self::cost($operation);
        if ($this->remaining < $cost) {
            return false;
        }
        $this->remaining -= $cost;
        return true;
    }

    /** Atomically pre-charge a fixed group before any operation in it begins. */
    public function chargePackage(array $operations): bool
    {
        $cost = self::costOf($operations);
        if ($this->remaining < $cost) {
            return false;
        }
        $this->remaining -= $cost;
        return true;
    }

    /** Refund an operation reserve that was never attempted. */
    public function refund(string $operation): void
    {
        $this->remaining += self::cost($operation);
        if ($this->remaining > $this->maxWork) {
            throw new \LogicException('session operation refund exceeds the original budget');
        }
    }

    /**
     * Earmark operations before side effects.
     *
     * @param list<string> $operations
     */
    public function reserve(string $package, array $operations): bool
    {
        if (isset($this->reserves[$package])) {
            throw new \LogicException('duplicate session operation reserve package');
        }
        $cost = self::costOf($operations);
        if ($this->remaining < $cost) {
            return false;
        }
        $this->remaining -= $cost;
        $counts = [];
        foreach ($operations as $operation) {
            $counts[$operation] = ($counts[$operation] ?? 0) + 1;
        }
        $this->reserves[$package] = $counts;
        return true;
    }

    /** Spend one earmarked operation without charging it a second time. */
    public function consumeReserved(string $package, string $operation): bool
    {
        $count = $this->reserves[$package][$operation] ?? 0;
        if ($count < 1) {
            return false;
        }
        if ($count === 1) {
            unset($this->reserves[$package][$operation]);
        } else {
            $this->reserves[$package][$operation] = $count - 1;
        }
        return true;
    }

    /** Refund only reserved operations that were never attempted. */
    public function refundUnused(string $package): void
    {
        $counts = $this->reserves[$package] ?? null;
        if ($counts === null) {
            return;
        }
        foreach ($counts as $operation => $count) {
            for ($i = 0; $i < $count; $i++) {
                $this->refund($operation);
            }
        }
        unset($this->reserves[$package]);
    }

    /** @return list<string> */
    public static function validationOperations(): array
    {
        return [
            'clearstatcache',
            'realpath',
            'is_link',
            'is_link',
            'realpath',
            'is_dir',
            'fileperms',
            'runtime_uid',
            'fileowner',
            'is_writable',
            'ini_get',
        ];
    }

    /** @return list<string> */
    public static function lockOperations(): array
    {
        return ['lock_attempt', 'open', 'close', 'unlock', 'chmod', 'flock'];
    }

    /** @return list<string> */
    public static function applyStartOperations(): array
    {
        $ini = ['ini_set', 'ini_get', 'realpath', 'realpath']; // save_path
        for ($setting = 1; $setting < 13; $setting++) {
            $ini[] = 'ini_set';
            $ini[] = 'ini_get';
        }
        return array_merge(
            self::validationOperations(),
            ['session_status'],
            $ini,
            ['session_start_reserve']
        );
    }

    /**
     * Maximum presented + post-start + rollback identity operations. The
     * list deliberately reserves the maximum package before any side effect;
     * unused operations are refunded only after decision-point telemetry.
     *
     * @return list<string>
     */
    public static function identityOperations(): array
    {
        return [
            // Presented identity, before cleanup/apply/start.
            'session_id',
            'session_name',
            'is_file',
            'clearstatcache',
            'stat',
            'hash_file',
            // Actual post-start identity and cookie parameters.
            'session_status',
            'session_id',
            'session_name',
            'session_get_cookie_params',
            'clearstatcache',
            'stat',
            'hash_file',
            // Post-abort identity verification and post-unlink absence.
            'session_status',
            'session_id',
            'is_file',
            'clearstatcache',
            'stat',
            'hash_file',
            'file_get_contents',
        ];
    }

    /** @return list<string> */
    public static function rollbackOperations(): array
    {
        return ['session_abort_reserve', 'headers_sent', 'setcookie', 'unlink'];
    }

    public static function validationCost(): int
    {
        return self::costOf(self::validationOperations());
    }

    public static function identityReserve(): int
    {
        return self::costOf(self::identityOperations());
    }

    /** Native rollback plus its single-attempt coordination lock package. */
    public static function rollbackReserve(): int
    {
        return self::costOf(self::rollbackOperations()) + self::costOf(self::lockOperations());
    }

    public static function applyStartReserve(): int
    {
        return self::costOf(self::applyStartOperations());
    }

    public static function onlineFixedReserve(): int
    {
        return self::validationCost()
            + self::costOf(self::lockOperations())
            + self::applyStartReserve()
            + self::identityReserve()
            + self::rollbackReserve();
    }

    public static function cliFixedReserve(): int
    {
        return self::validationCost() + self::costOf(self::lockOperations());
    }
}
