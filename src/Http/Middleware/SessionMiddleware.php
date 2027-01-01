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
 * stamped fresh while preserving old data. A failed regeneration throws;
 * the admitted boundary maps it to a contained post-start 503 and attempts
 * classification-aware rollback instead of continuing with a stale id.
 *
 * Expired-file cleanup is NOT performed here: since fix rounds 3–5
 * (ADR-0013–0015) it is a PRE-SESSION pass within the ONE shared end-to-end
 * operation budget C (validation + coordination + cleanup + apply/start +
 * identity/rollback reserves + releases), coordinated with session_start by the boundary stage after
 * counter admission and before any session file is created.
 */
final class SessionMiddleware
{
    public function __construct(private readonly SessionConfig $config)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->enforceExpiry();
        return $next($request);
    }

    /**
     * Enforce idle/absolute expiry without invoking downstream code. With
     * $touchActivity=false, fresh/corrupt/future/expired cleanup still runs but
     * a valid unexpired session keeps its previous last_activity timestamp.
     * The admitted boundary uses that mode before its working-state guard so
     * expiry failure can be contained before CSRF scope or controller execution.
     */
    public function enforceExpiry(bool $touchActivity = true): void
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
        } elseif ($touchActivity) {
            $_SESSION['last_activity'] = $now;
        }
    }

    /**
     * Recheck inclusive boundaries after working-state validation, then touch
     * activity only for a valid unexpired session. Direct legacy callers of
     * enforceExpiry() retain the default cleanup-plus-touch behavior.
     *
     * @internal Called by the admitted session boundary after its guard.
     */
    public function touchActivity(): void
    {
        $this->enforceExpiry();
    }

    /**
     * Remove all server-side state of the current session (logout flow and
     * integration tests). No-op when no session is active. In non-CLI SAPIs
     * the session cookie is also expired; CLI tests verify the server-side
     * deletion directly. Cookie and native destruction results are checked.
     * Request data remains intact when destruction fails so automatic
     * teardown cannot write the cleared logout state back to the session.
     *
     * @throws SessionLogoutException when cookie expiration or destruction fails
     */
    public function destroyCurrentSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $reasons = [];
        if (PHP_SAPI !== 'cli') {
            if (headers_sent()) {
                $reasons[] = 'io_cookie';
            } else {
                $params = session_get_cookie_params();
                try {
                    $expired = setcookie(session_name(), '', [
                        'expires' => time() - 42000,
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => $params['secure'],
                        'httponly' => $params['httponly'],
                        'samesite' => $params['samesite'] ?? 'Strict',
                    ]);
                } catch (\Throwable) {
                    $expired = false;
                }
                if (!$expired) {
                    $reasons[] = 'io_cookie';
                }
            }
        }

        try {
            $destroyed = session_destroy();
        } catch (\Throwable) {
            $destroyed = false;
        }
        if ($destroyed) {
            $_SESSION = [];
        } else {
            $reasons[] = 'io_destroy';
        }
        if ($reasons !== []) {
            throw new SessionLogoutException($reasons);
        }
    }

    private function discardAndRegenerate(int $now): void
    {
        $_SESSION = [];
        // A failed regeneration must fail closed instead of continuing with
        // a stale session id; the admitted boundary contains and rolls back.
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('session id regeneration failed; failing closed');
        }
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity'] = $now;
    }
}
