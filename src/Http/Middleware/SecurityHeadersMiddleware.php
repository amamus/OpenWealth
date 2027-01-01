<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;

/**
 * Security headers and HTTPS enforcement (M2 Task 1; prompt §58).
 *
 * Adds Content-Security-Policy (including frame-ancestors), Referrer-Policy,
 * X-Content-Type-Options, X-Frame-Options and Cache-Control: no-store to
 * every response — including early rejections, because this middleware
 * wraps the whole pipeline. HSTS is added on secure requests. Private
 * responses always win over any handler-set Cache-Control.
 *
 * HTTPS enforcement redirects insecure requests (308) to the CONFIGURED
 * canonical host — never to the client-supplied Host header — before any
 * controller work. Disable only for local development over plain HTTP.
 */
final class SecurityHeadersMiddleware
{
    private readonly bool $forceHttps;
    private readonly string $contentSecurityPolicy;
    private readonly string $referrerPolicy;
    private readonly string $canonicalHost;

    /** @param array<string, mixed> $config full application config (uses 'security' and 'app') */
    public function __construct(array $config)
    {
        $security = $config['security'] ?? [];
        if (!is_array($security)) {
            throw new \InvalidArgumentException('security config section must be an array');
        }
        $forceHttps = $security['force_https'] ?? true;
        if (!is_bool($forceHttps)) {
            throw new \InvalidArgumentException('security.force_https must be a boolean');
        }
        $this->forceHttps = $forceHttps;

        $csp = $security['content_security_policy'] ?? "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";
        if (!is_string($csp) || $csp === '') {
            throw new \InvalidArgumentException('security.content_security_policy must be a non-empty string');
        }
        $this->contentSecurityPolicy = $csp;

        $referrerPolicy = $security['referrer_policy'] ?? 'no-referrer';
        if (!is_string($referrerPolicy) || $referrerPolicy === '') {
            throw new \InvalidArgumentException('security.referrer_policy must be a non-empty string');
        }
        $this->referrerPolicy = $referrerPolicy;

        $app = $config['app'] ?? [];
        $canonicalHost = is_array($app) ? ($app['canonical_host'] ?? 'localhost') : 'localhost';
        if (!is_string($canonicalHost) || preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $canonicalHost) !== 1) {
            throw new \InvalidArgumentException('app.canonical_host must be a bare host name (no scheme, path or headers)');
        }
        $this->canonicalHost = $canonicalHost;
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->forceHttps && !$request->isSecure()) {
            return $this->withSecurityHeaders(
                new Response(308, ['Location' => 'https://' . $this->canonicalHost . $request->path()], ''),
                $request
            );
        }
        return $this->withSecurityHeaders($next($request), $request);
    }

    private function withSecurityHeaders(Response $response, Request $request): Response
    {
        $response = $response
            ->withHeader('Content-Security-Policy', $this->contentSecurityPolicy)
            ->withHeader('Referrer-Policy', $this->referrerPolicy)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Cache-Control', 'no-store');
        if ($request->isSecure()) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }
        return $response;
    }
}
