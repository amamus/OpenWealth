<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Session-bound CSRF protection (M2 Task 1; request scope amended in fix
 * round 4 / ADR-0014).
 *
 * Every non-GET state-changing request must present the token stored in the
 * admitted server-side session, via X-CSRF-Token or _csrf; hash_equals is
 * used. Missing/invalid tokens are rejected before the controller. Safe
 * methods are exempt only AFTER the admitted request-scope assertion.
 *
 * The shared CsrfTokenProvider issues tokens only inside the admitted request
 * scope. This middleware never starts a session. A directly constructed
 * middleware without the shared provider fails closed rather than creating an
 * external/unscoped session or token flow.
 */
final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private readonly CsrfTokenProvider $csrfTokens;

    public function __construct(
        private readonly ?Translator $translator = null,
        ?CsrfTokenProvider $csrfTokens = null,
    ) {
        $this->csrfTokens = $csrfTokens ?? new CsrfTokenProvider();
    }

    public function handle(Request $request, callable $next): Response
    {
        $rejection = $this->validate($request);
        return $rejection ?? $next($request);
    }

    /** Router before-handler hook: rejection Response, or null to proceed. */
    public function validate(Request $request): ?Response
    {
        $this->csrfTokens->assertRequestScope();
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return null;
        }
        $token = $this->csrfTokens->token();
        $provided = $request->header('X-CSRF-Token') ?? $this->bodyToken($request);
        if (!is_string($provided) || $provided === '') {
            return ErrorResponse::localized(403, 'csrf.token_missing', $this->translator);
        }
        if (!hash_equals($token, $provided)) {
            return ErrorResponse::localized(403, 'csrf.token_invalid', $this->translator);
        }
        return null;
    }

    /** Request-scoped accessor for forms/tests; never starts/logs a session. */
    public function token(): string
    {
        return $this->csrfTokens->token();
    }

    private function bodyToken(Request $request): ?string
    {
        $value = $request->body()['_csrf'] ?? null;
        return is_string($value) ? $value : null;
    }
}
