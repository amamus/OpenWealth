<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\Session\SessionConfig;

/**
 * Enforces the session boundary on every request (M2 Task 1, D-M2.4):
 * idle and absolute expiry with id regeneration, and explicit server-side
 * destruction for the logout flow. Runs after the session has been started
 * (SessionConfig::apply(), invoked by the pre-session boundary stage in fix
 * round 3) and before CSRF.
 *
 * Expiry is enforced logically on use via timestamps stored in the session
 * itself; the boundary is inclusive (exactly idle/absolute seconds of
 * inactivity expires). Corrupt or legacy state (non-integer or missing
 * timestamps alongside other data) and semantically impossible future
 * timestamps are discarded entirely and the id regenerated — they are never
 * stamped fresh while preserving old data. A failed regeneration throws
 * (contained by the kernel boundary) instead of continuing with a stale id.
 *
 * Expired-file cleanup is NOT performed here: since fix rounds 3–4
 * (ADR-0013/0014) it is a PRE-SESSION pass within the ONE shared end-to-end
 * operation budget C (validation + coordination + cleanup + apply/start +
 * releases), coordinated with session_start by the boundary stage after
 * counter admission and before any session file is created.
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
}
