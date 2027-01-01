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
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\WorkingStateException;

/**
 * The HTTP kernel (M2 Task 1; ADR-0011 and ADR-0013–0015).
 *
 * Pipeline order (outer to inner):
 *   WorkloadLimitMiddleware — EVERY-REQUEST admission, OUTERMOST: exactly
 *     one counter consume before ANY session side effect or rejection below
 *     (its own 429/503 rejections are decorated here)
 *   → SessionBoundaryMiddleware — ONE shared budget for validation/coordination/
 *     cleanup/apply-start/identity/maximum-rollback/releases; coordinated lock,
 *     cleanup, native start, checked release, then expiry and admitted CSRF scope.
 *     PRE_START failures are SATURATED; POST_START identity/release/expiry failures
 *     are contained 503 with classification-aware rollback and zero controller calls
 *   → Locale request scope — read-only persisted-locale resolution inside that
 *     admitted boundary; bounded header/default reset occurs before admission
 *   → SecurityHeadersMiddleware (HTTPS redirect + decoration)
 *   → RequestLimitMiddleware (bounded size/depth/JSON, size before parse)
 *   → Router::dispatch — matching produces 404/405 BEFORE the hook; the hook
 *     runs matched-route descriptor validation (WorkloadDescriptorValidator)
 *     then CSRF validation, then the controller (which may issue a token through
 *     the injected provider only inside this admitted request scope)
 *
 * The session is therefore initialised INSIDE the pipeline — after
 * admission, before CSRF — never at composition time. Pre-handle and post-handle
 * token issuance fail closed without side effects. Any Throwable inside
 * the pipeline becomes a safe localized error response; Task 1 deliberately
 * writes no logs (logging policy arrives with M8).
 */
final class Kernel
{
    private readonly LocaleNegotiator $locales;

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
        private readonly Translator $translator,
    ) {
        $locales = $translator->localeNegotiator();
        if (!$locales instanceof LocaleNegotiator) {
            throw new \InvalidArgumentException('Kernel requires the shared negotiator-backed translator graph');
        }
        // Derive scope from the exact Translator instance shared by consumers;
        // an optional/mismatched mutable locale graph is never accepted.
        $this->locales = $locales;
    }

    public function handle(Request $request): Response
    {
        try {
            // A genuine handle start rotates the shared generation exactly once.
            // Provider scope restoration inside a controller never rotates it.
            $this->csrfTokens->beginRequest();

            // Bounded header/default reset before admission; no session access.
            // This also prevents a reused kernel retaining the previous locale.
            $this->locales->beginRequest($request->header('Accept-Language'));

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

            // Locale scope is INSIDE SessionBoundary's downstream call: native
            // start, checked release and expiry have completed, and the CSRF
            // request scope is active. Entry is read-only; finally is idempotent.
            $downstream = $next;
            $next = function (Request $r) use ($downstream): Response {
                $this->locales->enterRequestScope();
                try {
                    return $downstream($r);
                } finally {
                    $this->locales->exitRequestScope();
                }
            };

            // Pre-session boundary: bounded cleanup under the coordination
            // lock, native start while holding it, checked release, then expiry.
            // PRE_START SATURATED and POST_START contained-503 rejections are
            // decorated here so no response leaves without mandatory headers.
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
        } catch (WorkingStateException $error) {
            // Controller-phase working-state failures map through the fixed
            // responder (M2 Task 3 slice 3A ruling) BEFORE the generic
            // boundary, and are decorated exactly once: no error response may
            // leave without the mandatory security/no-store headers. The
            // exception text itself is never disclosed.
            return $this->securityHeaders->decorate(
                WorkingStateErrorResponse::fromException($error, $this->translator),
                $request
            );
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
