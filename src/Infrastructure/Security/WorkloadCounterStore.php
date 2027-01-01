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
 * Buckets from earlier windows are removed on sight, so the number of bucket
 * files never exceeds maxClientBuckets. All read/modify/write cycles happen
 * under an exclusive flock, which makes updates atomic across parallel
 * processes. Counter files are tiny by construction.
 *
 * Client keys must be 64-char lowercase hex digests (keyed HMAC-SHA-256 of
 * the client address, derived by the middleware). Anything else — in
 * particular raw IP addresses — is refused, so raw IPs are structurally
 * never stored. No logs are written.
 */
final class WorkloadCounterStore
{
    private const CLIENT_KEY_PATTERN = '/^[0-9a-f]{64}$/';

    public function __construct(
        private readonly string $storagePath,
        private readonly int $windowSeconds,
        private readonly int $clientLimit,
        private readonly int $globalLimit,
        private readonly int $maxClientBuckets,
    ) {
        if ($windowSeconds <= 0 || $clientLimit <= 0 || $globalLimit <= 0 || $maxClientBuckets <= 0) {
            throw new \InvalidArgumentException('workload counter limits must be positive integers');
        }
        clearstatcache();
        if (is_link($storagePath) || !is_dir($storagePath)) {
            throw new \RuntimeException('workload storage path must be an existing directory; failing closed');
        }
        $perms = fileperms($storagePath);
        if ($perms !== false && ($perms & 0002) !== 0) {
            throw new \RuntimeException('workload storage must not be world-writable; failing closed');
        }
        if (!is_writable($storagePath)) {
            throw new \RuntimeException('workload storage must be writable; failing closed');
        }
    }

    public function consume(string $clientKey, int $now): WorkloadDecision
    {
        if (preg_match(self::CLIENT_KEY_PATTERN, $clientKey) !== 1) {
            throw new \InvalidArgumentException('client key must be a 64-char hex digest; raw addresses are never stored');
        }

        $windowStart = intdiv($now, $this->windowSeconds) * $this->windowSeconds;
        $retryAfter = max(1, $windowStart + $this->windowSeconds - $now);

        $lock = @fopen($this->storagePath . '/.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('workload storage lock cannot be opened; failing closed');
        }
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
        // Expire buckets from earlier windows and count the live ones.
        $liveBuckets = 0;
        $clientFile = null;
        $clientData = null;
        $clientBasename = 'client_' . $clientKey . '.count';
        foreach ($this->bucketFiles() as $file) {
            $data = $this->readCounter($file);
            if ($data === null || $data['window'] !== $windowStart) {
                @unlink($file);
                continue;
            }
            $liveBuckets++;
            if (basename($file) === $clientBasename) {
                $clientFile = $file;
                $clientData = $data;
            }
        }

        $globalFile = $this->storagePath . '/global.count';
        $global = $this->readCounter($globalFile);
        if ($global === null || $global['window'] !== $windowStart) {
            $global = ['window' => $windowStart, 'count' => 0];
        }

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

    /** @return list<string> */
    private function bucketFiles(): array
    {
        $entries = @scandir($this->storagePath);
        if ($entries === false) {
            return [];
        }
        $files = [];
        foreach ($entries as $entry) {
            if (preg_match('/^client_[0-9a-f]{64}\.count$/', $entry) === 1) {
                $files[] = $this->storagePath . '/' . $entry;
            }
        }
        return $files;
    }

    /** @return array{window: int, count: int}|null */
    private function readCounter(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data) || !isset($data['window'], $data['count']) || !is_int($data['window']) || !is_int($data['count'])) {
            // Unreadable/corrupt counter: treat as expired. An attacker able
            // to corrupt files in the private store already has filesystem
            // access; M3 replaces this backend with transactional storage.
            return null;
        }
        return ['window' => $data['window'], 'count' => $data['count']];
    }

    /** @param array{window: int, count: int} $data */
    private function writeCounter(string $file, array $data): void
    {
        $json = (string)json_encode($data);
        if (@file_put_contents($file, $json, LOCK_EX) === false) {
            throw new \RuntimeException('workload counter write failed; failing closed');
        }
    }
}
