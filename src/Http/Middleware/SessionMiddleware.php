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
 * timestamps alongside other data) is discarded entirely and the id
 * regenerated — it is never stamped fresh while preserving old data.
 *
 * File cleanup is a deterministic, application-owned hygiene pass (native GC
 * is disabled by SessionConfig): it streams the store with a DirectoryIterator
 * (constant memory), never touches the current session's own file, skips files
 * locked by in-flight requests, removes only files untouched for longer than
 * the absolute lifetime, and bounds BOTH total examination work
 * (cleanupBatch * TOTAL_EXAMINATION_MULTIPLIER files per call, fresh files
 * included) and deletions (cleanupBatch expired files per call).
 */
final class SessionMiddleware
{
    private const TOTAL_EXAMINATION_MULTIPLIER = 10;

    /** @var array{examined: int, removed: int} */
    private array $lastCleanupStats = ['examined' => 0, 'removed' => 0];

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
     * contains counts only, never session content).
     *
     * @return array{examined: int, removed: int}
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
        session_regenerate_id(true);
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
        try {
            $iterator = new \DirectoryIterator($storagePath);
        } catch (\UnexpectedValueException) {
            $this->lastCleanupStats = ['examined' => 0, 'removed' => 0];
            return;
        }

        foreach ($iterator as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $name = $entry->getFilename();
            if (!str_starts_with($name, 'sess_') || $name === $ownFile) {
                continue; // own file is never examined or touched
            }
            if (!$entry->isFile()) {
                continue;
            }
            if ($examined >= $examinationCap || $removed >= $deletionCap) {
                break; // both total examination work and deletions are bounded
            }
            $examined++;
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
                @unlink($file);
                $removed++;
            }
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $this->lastCleanupStats = ['examined' => $examined, 'removed' => $removed];
    }
}
