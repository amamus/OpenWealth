<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\Session\SessionConfig;

/**
 * Enforces the session boundary on every request (M2 Task 1, D-M2.4):
 * idle and absolute expiry with id regeneration, bounded cleanup of
 * expired native session files, and explicit server-side destruction for
 * the logout flow. Runs after SessionConfig::apply() and before CSRF.
 *
 * Expiry is enforced logically on use via timestamps stored in the session
 * itself; the boundary is inclusive (exactly idle/absolute seconds of
 * inactivity expires). Corrupt or legacy state (non-integer or missing
 * timestamps alongside other data) and semantically impossible future
 * timestamps are discarded entirely and the id regenerated — they are never
 * stamped fresh while preserving old data.
 *
 * File cleanup is a deterministic, application-owned hygiene pass (native GC
 * is disabled by SessionConfig): it streams the store with a DirectoryIterator
 * (constant memory), never touches the current session's own file, skips files
 * locked by in-flight requests, removes only files untouched for longer than
 * the absolute lifetime, and bounds BOTH total examination work
 * (cleanupBatch * TOTAL_EXAMINATION_MULTIPLIER entries per call) and deletions
 * (cleanupBatch expired files per call). EVERY traversed non-dot directory
 * entry — non-session files, directories, session-shaped directories and the
 * current session's own file — is charged against the total examination cap
 * BEFORE any prefix filtering or isFile() stat work, so the cap bounds total
 * directory work, not just deletion candidates. A failed unlink is never
 * counted as removed; it is reported explicitly as a delete failure and the
 * file remains for a later pass.
 */
final class SessionMiddleware
{
    private const TOTAL_EXAMINATION_MULTIPLIER = 10;

    /** @var array{examined: int, removed: int, delete_failures: int} */
    private array $lastCleanupStats = ['examined' => 0, 'removed' => 0, 'delete_failures' => 0];

    public function __construct(private readonly SessionConfig $config)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('SessionMiddleware requires an active session; SessionConfig::apply() must run first');
        }

        $now = time();
        $createdAt = $_SESSION['created_at'] ?? null;
        $lastActivity = $_SESSION['last_activity'] ?? null;

        if ($_SESSION === []) {
            // Fresh session: stamp both lifetimes.
            $_SESSION['created_at'] = $now;
            $_SESSION['last_activity'] = $now;
        } elseif (!is_int($createdAt) || !is_int($lastActivity)) {
            // Corrupt or legacy state: discard everything and regenerate the
            // id so malformed data can never be preserved under a fresh
            // lifetime (fail closed).
            $this->discardAndRegenerate($now);
        } elseif ($createdAt > $now || $lastActivity > $now) {
            // Semantically impossible future timestamps (corrupted or locally
            // manipulated state) must never extend lifetimes: discard
            // everything and regenerate the id (fix round 2, Minor 3).
            $this->discardAndRegenerate($now);
        } elseif ($now - $createdAt >= $this->config->absoluteSeconds() || $now - $lastActivity >= $this->config->idleSeconds()) {
            // Expired (inclusive boundary): discard all server-side state and
            // regenerate the id so a stale cookie can never resurrect data.
            $this->discardAndRegenerate($now);
        } else {
            $_SESSION['last_activity'] = $now;
        }

        $this->cleanupExpiredFiles($now);

        return $next($request);
    }

    /**
     * Telemetry for the last cleanup pass (operations monitoring and tests;
     * contains counts only, never session content). delete_failures reports
     * expired files whose unlink() failed; they are NOT counted as removed
     * and remain for a later pass.
     *
     * @return array{examined: int, removed: int, delete_failures: int}
     */
    public function lastCleanupStats(): array
    {
        return $this->lastCleanupStats;
    }

    /**
     * Remove all server-side state of the current session (logout flow and
     * integration tests). No-op when no session is active. In non-CLI SAPIs
     * the session cookie is also expired; CLI tests verify the server-side
     * deletion directly.
     */
    public function destroyCurrentSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Strict',
            ]);
        }
        session_destroy();
    }

    private function discardAndRegenerate(int $now): void
    {
        $_SESSION = [];
        // Fix round 3 (re-review Minor 4): a failed regeneration must fail
        // closed — the kernel boundary contains the throw as a decorated 500 —
        // instead of continuing with a stale session id.
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('session id regeneration failed; failing closed');
        }
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity'] = $now;
    }

    private function cleanupExpiredFiles(int $now): void
    {
        $storagePath = rtrim($this->config->storagePath(), '/\\');
        $threshold = $now - $this->config->absoluteSeconds();
        $deletionCap = $this->config->cleanupBatch();
        $examinationCap = $deletionCap * self::TOTAL_EXAMINATION_MULTIPLIER;
        $ownFile = 'sess_' . session_id();

        $examined = 0;
        $removed = 0;
        $deleteFailures = 0;
        try {
            $iterator = new \DirectoryIterator($storagePath);
        } catch (\UnexpectedValueException) {
            $this->lastCleanupStats = ['examined' => 0, 'removed' => 0, 'delete_failures' => 0];
            return;
        }

        foreach ($iterator as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            if ($removed >= $deletionCap) {
                break; // deletion cap reached: stop all further work
            }
            if ($examined >= $examinationCap) {
                break; // total examination work is bounded
            }
            // Charge EVERY traversed non-dot entry against the total cap
            // BEFORE any filtering or stat work: non-session files,
            // directories, session-shaped directories and the current
            // session's own file all consume examination budget, so the cap
            // bounds total directory work (fix round 2, Important 3).
            $examined++;
            $name = $entry->getFilename();
            if ($name === $ownFile || !str_starts_with($name, 'sess_')) {
                continue; // own file is charged but never touched
            }
            if (!$entry->isFile()) {
                continue;
            }
            $file = $entry->getPathname();
            clearstatcache(true, $file);
            $mtime = @filemtime($file);
            if ($mtime === false || $mtime >= $threshold) {
                continue; // fresh file: examined but never removed
            }
            $handle = @fopen($file, 'r');
            if ($handle === false) {
                continue;
            }
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                // Locked by an in-flight request: never delete underneath it.
                fclose($handle);
                continue;
            }
            clearstatcache(true, $file);
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $threshold) {
                if (@unlink($file)) {
                    $removed++;
                } else {
                    // Explicit failure handling: a failed deletion is never
                    // counted as removed; the file remains and is retried on
                    // a later pass. The examination cap still bounds the
                    // number of attempts per pass.
                    $deleteFailures++;
                }
            }
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $this->lastCleanupStats = ['examined' => $examined, 'removed' => $removed, 'delete_failures' => $deleteFailures];
    }
}
