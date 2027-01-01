<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Session-bound CSRF protection (M2 Task 1; prompt §58).
 *
 * Every non-GET state-changing request (POST/PUT/PATCH/DELETE/...) must
 * present the token stored in the server-side session, via the
 * X-CSRF-Token header or the _csrf body field; comparison uses
 * hash_equals. Missing and invalid tokens are rejected with 403 before the
 * handler. GET/HEAD/OPTIONS are exempt.
 *
 * The middleware fail-closes loudly (LogicException) when no native session
 * is active — the session must be initialised before CSRF validation, which
 * the pipeline ordering test proves. token() is the accessor for form
 * rendering and tests; the token is never logged.
 */
final class CsrfMiddleware
{
    private const SESSION_KEY = 'csrf_token';
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param Translator|null $translator optional; when wired, rejections
     *        carry the localized dictionary message alongside the stable code
     *        (fix round 1, Important 8)
     */
    public function __construct(private readonly ?Translator $translator = null)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $rejection = $this->validate($request);
        return $rejection ?? $next($request);
    }

    /**
     * Router before-handler hook: returns a rejection Response, or null when
     * the request may proceed to the controller.
     */
    public function validate(Request $request): ?Response
    {
        $this->assertActiveSession();
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return null;
        }
        $token = $this->token();
        $provided = $request->header('X-CSRF-Token') ?? $this->bodyToken($request);
        if (!is_string($provided) || $provided === '') {
            return ErrorResponse::localized(403, 'csrf.token_missing', $this->translator);
        }
        if (!hash_equals($token, $provided)) {
            return ErrorResponse::localized(403, 'csrf.token_invalid', $this->translator);
        }
        return null;
    }

    /**
     * The current session's CSRF token, generating and persisting one on
     * first use. For form rendering and tests; never logged.
     */
    public function token(): string
    {
        $this->assertActiveSession();
        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_string($existing) && preg_match('/^[0-9a-f]{64}$/', $existing) === 1) {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;
        return $token;
    }

    private function assertActiveSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('CsrfMiddleware requires an active session; initialise the session before CSRF validation');
        }
    }

    private function bodyToken(Request $request): ?string
    {
        $value = $request->body()['_csrf'] ?? null;
        return is_string($value) ? $value : null;
    }
}
