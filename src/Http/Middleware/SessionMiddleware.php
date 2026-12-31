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
 * itself; file cleanup is a conservative hygiene pass that only removes
 * files untouched for longer than the absolute lifetime, skips files locked
 * by in-flight requests, never touches the current session's own file, and
 * examines/removes at most SessionConfig::cleanupBatch() expired files per
 * call.
 */
final class SessionMiddleware
{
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

        if (!is_int($createdAt) || !is_int($lastActivity)) {
            // Fresh session: stamp both lifetimes.
            $_SESSION['created_at'] = $now;
            $_SESSION['last_activity'] = $now;
        } elseif ($now - $createdAt > $this->config->absoluteSeconds() || $now - $lastActivity > $this->config->idleSeconds()) {
            // Expired: discard all server-side state and regenerate the id so
            // a stale cookie can never resurrect expired data.
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['created_at'] = $now;
            $_SESSION['last_activity'] = $now;
        } else {
            $_SESSION['last_activity'] = $now;
        }

        $this->cleanupExpiredFiles($now);

        return $next($request);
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

    private function cleanupExpiredFiles(int $now): void
    {
        $storagePath = rtrim($this->config->storagePath(), '/\\');
        $threshold = $now - $this->config->absoluteSeconds();
        $batch = $this->config->cleanupBatch();
        $ownFile = 'sess_' . session_id();

        $entries = @scandir($storagePath);
        if ($entries === false) {
            return;
        }

        $examined = 0;
        foreach ($entries as $entry) {
            if (!str_starts_with($entry, 'sess_') || $entry === $ownFile) {
                continue;
            }
            $file = $storagePath . '/' . $entry;
            if (!is_file($file)) {
                continue;
            }
            clearstatcache(true, $file);
            $mtime = @filemtime($file);
            if ($mtime === false || $mtime >= $threshold) {
                // Not expired: does not consume the bounded batch budget.
                continue;
            }
            if ($examined >= $batch) {
                break;
            }
            $examined++;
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
            }
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
