<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\Middleware\CsrfMiddleware;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Middleware\SessionBoundaryMiddleware;
use OpenWealth\Http\Middleware\WorkloadDescriptorValidator;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;

/**
 * The HTTP kernel (M2 Task 1; pipeline reordered in fix round 2, ADR-0011,
 * and in fix round 3, Risk A / ADR-0013).
 *
 * Pipeline order (outer to inner):
 *   WorkloadLimitMiddleware — EVERY-REQUEST admission, OUTERMOST: exactly
 *     one counter consume before ANY session side effect or rejection below
 *     (its own 429/503 rejections are decorated here)
 *   → SessionBoundaryMiddleware — bounded PRE-SESSION cleanup under the
 *     same-store coordination lock, then session_start, then session expiry
 *     (its SATURATED 503 rejections are decorated here; a saturation or
 *     admission rejection prevents session_start entirely)
 *   → SecurityHeadersMiddleware (HTTPS redirect + decoration)
 *   → RequestLimitMiddleware (bounded size/depth/JSON, size before parse)
 *   → Router::dispatch — matching produces 404/405 BEFORE the hook; the hook
 *     runs matched-route descriptor validation (WorkloadDescriptorValidator)
 *     then CSRF, then the controller
 *
 * The session is therefore initialised INSIDE the pipeline — after
 * admission, before CSRF — never at composition time. Any Throwable inside
 * the pipeline becomes a safe localized error response; Task 1 deliberately
 * writes no logs (logging policy arrives with M8).
 */
final class Kernel
{
    public function __construct(
        private readonly SessionBoundaryMiddleware $sessionBoundary,
        private readonly SecurityHeadersMiddleware $securityHeaders,
        private readonly RequestLimitMiddleware $requestLimit,
        private readonly WorkloadLimitMiddleware $workloadLimit,
        private readonly WorkloadDescriptorValidator $workloadValidator,
        private readonly Router $router,
        private readonly CsrfMiddleware $csrf,
        private readonly ErrorController $errorController,
        private readonly CsrfTokenProvider $csrfTokens,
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
            // HTTPS enforcement redirect (after session start, before routing).
            $next = fn(Request $r): Response => $this->securityHeaders->handle($r, $next);
            // Pre-session boundary: bounded cleanup under the coordination
            // lock, then session_start, then session expiry. Its own
            // SATURATED 503 rejections are decorated here so no response
            // leaves without the mandatory security headers.
            $next = fn(Request $r): Response => $this->securityHeaders->decorate(
                $this->sessionBoundary->handle($r, $next),
                $r
            );
            // Every-request admission OUTERMOST: exactly ONE counter consume
            // before any session side effect or rejection below; its own
            // 429/503 rejections are decorated here so no response leaves
            // without the mandatory security headers.
            $next = fn(Request $r): Response => $this->securityHeaders->decorate(
                $this->workloadLimit->handle($r, $next),
                $r
            );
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
     * Request-scoped CSRF accessor for an admitted controller/form flow.
     * Pre-handle and post-handle issuance is intentionally unsupported and
     * fails closed without side effects; never starts/logs a session/token.
     */
    public function csrfToken(): string
    {
        return $this->csrfTokens->token();
    }
}
