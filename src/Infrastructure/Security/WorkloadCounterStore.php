<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Security;

/**
 * Bounded, atomic, file-backed request counters for workload admission
 * (M2 Task 1; replaced by the database-backed rate limiter in M3).
 *
 * Storage layout inside the configured private directory (outside public/):
 *   .lock                 serialises every consume() across processes
 *   global.count          {"window": <int>, "count": <int>}
 *   client_<64 hex>.count per-client bucket, same shape
 *
 * Windows are fixed and epoch-aligned (window = floor(now / windowSeconds)).
 * Well-formed buckets from earlier windows are removed on sight, so the
 * number of bucket files never exceeds maxClientBuckets. All read/modify/
 * write cycles happen under an exclusive flock, which makes updates atomic
 * across parallel processes. Counter files are tiny by construction.
 *
 * Fix round 1 hardening (review round 1, Important 4/5):
 * - The storage directory must be an existing, symlink-safe (final component
 *   and parent), runtime-user-owned directory with mode EXACTLY 0700, and —
 *   when the public root is known — outside the public web root. Counter and
 *   lock files are written with mode 0600.
 * - Counter reads are bounded (at most 256 bytes) and schema-exact: exactly
 *   the integer keys {window, count}, both nonnegative. ANY corrupt counter
 *   encountered during a consume produces a closed capacity decision (503)
 *   WITHOUT modifying or deleting the file — corruption never resets a
 *   budget and never destroys operator evidence; removing the file restores
 *   service.
 *
 * Fix round 2 hardening (re-review round 2, Important 4):
 * - Bucket enumeration is bounded STREAMING work (DirectoryIterator, no
 *   scandir materialization): every traversed non-dot entry is charged
 *   against a hard total-work cap of maxClientBuckets * 4 + 16. Enumeration
 *   failure, cap excess, a listed entry that is not readable as a counter at
 *   read time, and a failed expired-bucket unlink ALL produce a closed
 *   503/error decision — none of them may create a fresh budget or silently
 *   accumulate stale files.
 * - Window semantics are fail-closed: only an earlier EPOCH-ALIGNED window
 *   expires normally (bucket removed on sight, global restarted at zero).
 *   A future-relative or misaligned stored window (corruption or clock
 *   rollback) fails closed without resetting, rewriting or deleting anything.
 *
 * Client keys must be 64-char lowercase hex digests (keyed HMAC-SHA-256 of
 * the client address, derived by the middleware). Anything else — in
 * particular raw IP addresses — is refused, so raw IPs are structurally
 * never stored. No logs are written.
 */
final class WorkloadCounterStore
{
    private const CLIENT_KEY_PATTERN = '/^[0-9a-f]{64}$/';
    private const REQUIRED_DIRECTORY_MODE = 0700;
    private const COUNTER_FILE_MODE = 0600;
    /** Counter files are tiny by construction; anything larger is corrupt. */
    private const MAX_COUNTER_BYTES = 256;
    /**
     * Hard total-work bound for one enumeration pass, tied to
     * maxClientBuckets: every traversed non-dot directory entry is charged
     * (fix round 2, Important 4). Normal operation needs at most
     * maxClientBuckets live buckets + .lock + global.count, so the multiplier
     * and allowance leave headroom while still bounding total work.
     */
    private const TOTAL_WORK_MULTIPLIER = 4;
    private const TOTAL_WORK_ALLOWANCE = 16;

    public function __construct(
        private readonly string $storagePath,
        private readonly int $windowSeconds,
        private readonly int $clientLimit,
        private readonly int $globalLimit,
        private readonly int $maxClientBuckets,
        private readonly ?string $publicRoot = null,
    ) {
        if ($windowSeconds <= 0 || $clientLimit <= 0 || $globalLimit <= 0 || $maxClientBuckets <= 0) {
            throw new \InvalidArgumentException('workload counter limits must be positive integers');
        }
        // Fix round 3 (re-review Minor 3): checked work-cap arithmetic. The
        // enumeration cap is maxClientBuckets * TOTAL_WORK_MULTIPLIER +
        // TOTAL_WORK_ALLOWANCE; refuse values whose multiplication would
        // overflow to float and destroy the integer bound.
        $maxSafeBuckets = intdiv(PHP_INT_MAX - self::TOTAL_WORK_ALLOWANCE, self::TOTAL_WORK_MULTIPLIER);
        if ($maxClientBuckets > $maxSafeBuckets) {
            throw new \InvalidArgumentException('workload counter max_client_buckets is too large (work-cap arithmetic would overflow); failing closed');
        }
        $this->assertSafeStoragePath();
    }

    public function consume(string $clientKey, int $now): WorkloadDecision
    {
        if (preg_match(self::CLIENT_KEY_PATTERN, $clientKey) !== 1) {
            throw new \InvalidArgumentException('client key must be a 64-char hex digest; raw addresses are never stored');
        }

        $windowStart = intdiv($now, $this->windowSeconds) * $this->windowSeconds;
        $retryAfter = max(1, $windowStart + $this->windowSeconds - $now);

        $lockPath = $this->storagePath . '/.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new \RuntimeException('workload storage lock cannot be opened; failing closed');
        }
        @chmod($lockPath, self::COUNTER_FILE_MODE);
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('workload storage lock cannot be acquired; failing closed');
            }
            try {
                return $this->consumeLocked($clientKey, $windowStart, $retryAfter);
            } finally {
                flock($lock, LOCK_UN);
            }
        } finally {
            fclose($lock);
        }
    }

    private function consumeLocked(string $clientKey, int $windowStart, int $retryAfter): WorkloadDecision
    {
        // Expire well-formed buckets from earlier windows and count the live
        // ones. ANY corrupt counter fails the whole consume closed (503)
        // without touching the file.
        $liveBuckets = 0;
        $clientFile = null;
        $clientData = null;
        $clientBasename = 'client_' . $clientKey . '.count';
        $workCap = $this->maxClientBuckets * self::TOTAL_WORK_MULTIPLIER + self::TOTAL_WORK_ALLOWANCE;
        $examined = 0;
        try {
            $iterator = new \DirectoryIterator($this->storagePath);
        } catch (\UnexpectedValueException) {
            // Enumeration failure must never be treated as an empty store:
            // that would grant a fresh client budget (fix round 2,
            // Important 4 — controller probe: second consume allowed at
            // client limit 1 after scandir failure).
            return new WorkloadDecision(false, 0, true);
        }
        foreach ($iterator as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            // Charge EVERY traversed non-dot entry against the hard total-work
            // bound BEFORE any filtering: the bound limits total directory
            // work, not just bucket candidates (fix round 2, Important 4).
            $examined++;
            if ($examined > $workCap) {
                // Bound exceeded: fail closed. Unexamined entries are never
                // treated as absent (that would grant a fresh budget).
                return new WorkloadDecision(false, 0, true);
            }
            $name = $entry->getFilename();
            if (preg_match('/^client_[0-9a-f]{64}\.count$/', $name) !== 1) {
                continue;
            }
            $file = $entry->getPathname();
            $read = $this->readCounter($file);
            if ($read['state'] === 'corrupt') {
                return new WorkloadDecision(false, 0, true);
            }
            if ($read['state'] === 'missing') {
                // Listed at enumeration but not readable as a counter file
                // while we hold the exclusive lock (vanished entry, dangling
                // symlink, non-regular file): fail closed — a read failure
                // must never be treated as absence, which would grant a fresh
                // budget (fix round 2, Important 4).
                return new WorkloadDecision(false, 0, true);
            }
            $data = $read['data'];
            if ($data['window'] !== $windowStart) {
                if ($data['window'] % $this->windowSeconds !== 0 || $data['window'] > $windowStart) {
                    // Future-relative or misaligned stored window (corruption
                    // or clock rollback): fail closed WITHOUT resetting or
                    // deleting anything — a mismatched window must never
                    // refresh a budget (fix round 2, Important 4).
                    return new WorkloadDecision(false, 0, true);
                }
                // Normal forward expiry: the bucket belongs to an earlier
                // epoch-aligned window and is removed on sight.
                if (!@unlink($file)) {
                    // Failed expired-bucket deletion must not permit a
                    // capacity bypass or silent stale accumulation: fail
                    // closed and leave the file for operator attention.
                    return new WorkloadDecision(false, 0, true);
                }
                continue;
            }
            $liveBuckets++;
            if ($name === $clientBasename) {
                $clientFile = $file;
                $clientData = $data;
            }
        }

        $globalFile = $this->storagePath . '/global.count';
        $globalRead = $this->readCounter($globalFile);
        if ($globalRead['state'] === 'corrupt') {
            return new WorkloadDecision(false, 0, true);
        }
        if ($globalRead['state'] === 'ok' && $globalRead['data']['window'] !== $windowStart) {
            $globalWindow = $globalRead['data']['window'];
            if ($globalWindow % $this->windowSeconds !== 0 || $globalWindow > $windowStart) {
                // Future-relative or misaligned global window: fail closed
                // instead of resetting the budget to zero.
                return new WorkloadDecision(false, 0, true);
            }
        }
        $global = $globalRead['state'] === 'ok' && $globalRead['data']['window'] === $windowStart
            ? $globalRead['data']
            : ['window' => $windowStart, 'count' => 0];

        // Capacity ceiling: a new client beyond the bucket bound gets 503.
        if ($clientFile === null && $liveBuckets >= $this->maxClientBuckets) {
            return new WorkloadDecision(false, 0, true);
        }
        // Client throttle, then global throttle; checks happen before any
        // increment so a rejected consume never consumes budget.
        if ($clientData !== null && $clientData['count'] >= $this->clientLimit) {
            return new WorkloadDecision(false, $retryAfter);
        }
        if ($global['count'] >= $this->globalLimit) {
            return new WorkloadDecision(false, $retryAfter);
        }

        $global['count']++;
        $this->writeCounter($globalFile, $global);

        if ($clientFile === null) {
            $clientFile = $this->storagePath . '/' . $clientBasename;
            $clientData = ['window' => $windowStart, 'count' => 0];
        }
        $clientData['count']++;
        $this->writeCounter($clientFile, $clientData);

        return new WorkloadDecision(true);
    }

    /**
     * Bounded, schema-exact counter read with an explicit tri-state so
     * corruption is distinguishable from absence (review round 1,
     * Important 5).
     *
     * @return array{state: 'missing'|'ok'|'corrupt', data: array{window: int, count: int}|null}
     */
    private function readCounter(string $file): array
    {
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return ['state' => 'missing', 'data' => null];
        }
        $size = @filesize($file);
        if ($size === false || $size > self::MAX_COUNTER_BYTES) {
            return ['state' => 'corrupt', 'data' => null];
        }
        $raw = @file_get_contents($file, false, null, 0, self::MAX_COUNTER_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_COUNTER_BYTES) {
            return ['state' => 'corrupt', 'data' => null];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)
            || count($data) !== 2
            || !array_key_exists('window', $data)
            || !array_key_exists('count', $data)
            || !is_int($data['window'])
            || !is_int($data['count'])
            || $data['window'] < 0
            || $data['count'] < 0
        ) {
            return ['state' => 'corrupt', 'data' => null];
        }
        return ['state' => 'ok', 'data' => ['window' => $data['window'], 'count' => $data['count']]];
    }

    /** @param array{window: int, count: int} $data */
    private function writeCounter(string $file, array $data): void
    {
        $json = (string)json_encode($data);
        if (@file_put_contents($file, $json, LOCK_EX) === false) {
            throw new \RuntimeException('workload counter write failed; failing closed');
        }
        // Owner-only counter files (defense in depth behind the 0700 directory).
        @chmod($file, self::COUNTER_FILE_MODE);
    }

    /**
     * The storage directory must be private and symlink-safe, and — when the
     * public root is known — outside the public web root (review round 1,
     * Important 4). Mirrors the session-store boundary.
     */
    private function assertSafeStoragePath(): void
    {
        clearstatcache();

        // Symlink-safe: neither the storage directory nor its parent may be a
        // symlink, so the write target cannot be redirected after validation.
        if (is_link($this->storagePath) || is_link(dirname($this->storagePath))) {
            throw new \RuntimeException('workload storage path and its parent must not be symlinks; failing closed');
        }

        $storage = realpath($this->storagePath);
        if ($storage === false || !is_dir($storage)) {
            throw new \RuntimeException('workload storage path must be an existing directory; failing closed');
        }

        if ($this->publicRoot !== null) {
            $publicRoot = realpath($this->publicRoot);
            if ($publicRoot === false) {
                throw new \RuntimeException('workload public root cannot be verified; failing closed');
            }
            if ($storage === $publicRoot || str_starts_with($storage, $publicRoot . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('workload storage must be outside the public web root; failing closed');
            }
        }

        $perms = fileperms($storage);
        if ($perms === false || ($perms & 0777) !== self::REQUIRED_DIRECTORY_MODE) {
            throw new \RuntimeException('workload storage directory mode must be exactly 0700 (owner-only); failing closed');
        }
        $runtimeUid = function_exists('posix_getuid') ? posix_getuid() : getmyuid();
        if (fileowner($storage) !== $runtimeUid) {
            throw new \RuntimeException('workload storage must be owned by the runtime user; failing closed');
        }
        if (!is_writable($storage)) {
            throw new \RuntimeException('workload storage must be writable; failing closed');
        }
    }
}
