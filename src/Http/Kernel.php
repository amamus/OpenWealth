<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\Middleware\CsrfMiddleware;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Middleware\SessionMiddleware;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;

/**
 * The HTTP kernel (M2 Task 1): composes the middleware pipeline in the
 * mandated order — session expiry, security headers, request limits,
 * workload admission, router with the CSRF before-handler hook, controller —
 * and wraps everything in the safe error boundary.
 *
 * Pipeline order (outer to inner):
 *   SessionMiddleware → SecurityHeadersMiddleware → RequestLimitMiddleware
 *   → WorkloadLimitMiddleware → Router::dispatch(…, CSRF hook) → controller
 *
 * The session itself is initialised earlier, at composition time
 * (SessionConfig::apply() in the bootstrap), so it is active before CSRF.
 * Any Throwable inside the pipeline becomes a safe localized error response;
 * Task 1 deliberately writes no logs (logging policy arrives with M8).
 */
final class Kernel
{
    public function __construct(
        private readonly SessionMiddleware $sessionMiddleware,
        private readonly SecurityHeadersMiddleware $securityHeaders,
        private readonly RequestLimitMiddleware $requestLimit,
        private readonly WorkloadLimitMiddleware $workloadLimit,
        private readonly Router $router,
        private readonly CsrfMiddleware $csrf,
        private readonly ErrorController $errorController,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            $next = fn(Request $r): Response => $this->router->dispatch(
                $r,
                fn(Request $inner): ?Response => $this->csrf->validate($inner)
            );
            $next = fn(Request $r): Response => $this->workloadLimit->handle($r, $next);
            $next = fn(Request $r): Response => $this->requestLimit->handle($r, $next);
            $next = fn(Request $r): Response => $this->securityHeaders->handle($r, $next);
            $next = fn(Request $r): Response => $this->sessionMiddleware->handle($r, $next);
            return $next($request);
        } catch (\Throwable) {
            // The exception unwound past the security-headers middleware, so
            // decorate the error response explicitly: no error response may
            // leave without the mandatory security/no-store headers (review
            // round 1, Important 6). The throwable itself is never disclosed.
            return $this->securityHeaders->decorate(($this->errorController)($request), $request);
        }
    }

    /**
     * CSRF token accessor for form rendering and tests (delegates to the
     * CSRF middleware; never logs the token).
     */
    public function csrfToken(): string
    {
        return $this->csrf->token();
    }
}
