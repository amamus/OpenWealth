<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\Middleware\CsrfMiddleware;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Middleware\SessionMiddleware;
use OpenWealth\Http\Middleware\WorkloadDescriptorValidator;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;

/**
 * The HTTP kernel (M2 Task 1; pipeline reordered in fix round 2, ADR-0011).
 *
 * Pipeline order (outer to inner):
 *   SessionMiddleware
 *   → security-header decoration wrapper (every response below is decorated,
 *     including admission rejections)
 *   → WorkloadLimitMiddleware — EVERY-REQUEST admission: exactly one counter
 *     consume before ANY rejection below
 *   → SecurityHeadersMiddleware (HTTPS redirect + decoration)
 *   → RequestLimitMiddleware (bounded size/depth/JSON, size before parse)
 *   → Router::dispatch — matching produces 404/405 BEFORE the hook; the hook
 *     runs matched-route descriptor validation (WorkloadDescriptorValidator)
 *     then CSRF, then the controller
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
        private readonly WorkloadDescriptorValidator $workloadValidator,
        private readonly Router $router,
        private readonly CsrfMiddleware $csrf,
        private readonly ErrorController $errorController,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            // Innermost: router. Matching produces 404/405 before the hook;
            // the hook runs matched-route descriptor validation, then CSRF,
            // then the controller.
            $next = fn(Request $r): Response => $this->router->dispatch(
                $r,
                fn(Request $inner, RouteWorkload $workload): ?Response =>
                    $this->workloadValidator->validate($inner, $workload) ?? $this->csrf->validate($inner)
            );
            // Request limits (bounded size/depth/JSON, size before parse).
            $next = fn(Request $r): Response => $this->requestLimit->handle($r, $next);
            // HTTPS enforcement redirect (after admission).
            $next = fn(Request $r): Response => $this->securityHeaders->handle($r, $next);
            // Every-request admission: exactly ONE counter consume before any
            // rejection below; its own 429/503 rejections are decorated here
            // so no response leaves without the mandatory security headers.
            $next = fn(Request $r): Response => $this->securityHeaders->decorate(
                $this->workloadLimit->handle($r, $next),
                $r
            );
            // Session expiry/cleanup outermost.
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
