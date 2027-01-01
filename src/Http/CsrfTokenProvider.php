<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Request-scoped, session-bound CSRF token issuer (M2 Task 1 fix round 4,
 * Risk B / ADR-0014).
 *
 * The composition root shares one provider with the session boundary, CSRF
 * middleware, kernel accessor and route/controllers. Only the admitted
 * SessionBoundaryMiddleware enters request scope, after session startup and
 * expiry processing; it exits in finally around the downstream pipeline.
 * token() checks scope BEFORE reading or generating state. Pre-handle and
 * post-handle issuance therefore fail closed without session_start, token
 * creation, rotation, file creation, output or logging.
 */
final class CsrfTokenProvider
{
    private const SESSION_KEY = 'csrf_token';

    private bool $requestScope = false;
    private ?object $requestGeneration = null;

    /**
     * Rotate the kernel-owned generation exactly once at genuine handle start.
     * Scope entry/exit and manual native reopen never call this method.
     *
     * @internal Called only by Kernel::handle().
     */
    public function beginRequest(): object
    {
        if ($this->requestScope) {
            throw new \LogicException('CSRF request scope is already active');
        }
        $this->requestGeneration = new \stdClass();
        return $this->requestGeneration;
    }

    /** @internal Return the current generation without requiring active scope. */
    public function requestGeneration(): object
    {
        if ($this->requestGeneration === null) {
            throw new \LogicException('CSRF request generation requires Kernel::handle()');
        }
        return $this->requestGeneration;
    }

    /** @internal Called only by the admitted session boundary. */
    public function enterRequestScope(): void
    {
        if ($this->requestScope) {
            throw new \LogicException('CSRF request scope is already active');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('CSRF request scope requires an admitted active session');
        }
        $this->requestScope = true;
    }

    /** @internal Called by the admitted session boundary in finally. */
    public function exitRequestScope(): void
    {
        $this->requestScope = false;
    }

    public function assertRequestScope(): void
    {
        if (!$this->requestScope || session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('CSRF tokens require an admitted active request scope');
        }
    }

    /**
     * Return the current admitted session's token, generating and persisting
     * one on first use. Never starts a session and never logs the token.
     */
    public function token(): string
    {
        $this->assertRequestScope();
        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_string($existing) && preg_match('/^[0-9a-f]{64}$/', $existing) === 1) {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;
        return $token;
    }
}
