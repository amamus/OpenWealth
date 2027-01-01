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
 * controller work, preserving the original query string (control bytes
 * stripped). Disable only for local development over plain HTTP.
 */
final class SecurityHeadersMiddleware
{
    /**
     * Fixed safe header values (single source of truth). The composition
     * root's last-resort error boundary reuses these constants so the final
     * fallback carries the complete mandatory set without any configuration,
     * dictionary or template (fix round 2, Important 5).
     */
    public const DEFAULT_CONTENT_SECURITY_POLICY = "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";
    public const DEFAULT_REFERRER_POLICY = 'no-referrer';
    public const STRICT_TRANSPORT_SECURITY = 'max-age=31536000';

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

        $csp = $security['content_security_policy'] ?? self::DEFAULT_CONTENT_SECURITY_POLICY;
        if (!is_string($csp) || $csp === '') {
            throw new \InvalidArgumentException('security.content_security_policy must be a non-empty string');
        }
        $this->contentSecurityPolicy = $csp;

        $referrerPolicy = $security['referrer_policy'] ?? self::DEFAULT_REFERRER_POLICY;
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
            // Preserve the original query string (locale, mode and other
            // canonical input must survive the redirect), stripped of any
            // residual control bytes so no raw CR/LF can reach the header.
            $location = 'https://' . $this->canonicalHost . $request->path();
            $queryString = $this->sanitizeQueryString($request->queryString());
            if ($queryString !== '') {
                $location .= '?' . $queryString;
            }
            return $this->decorate(new Response(308, ['Location' => $location], ''), $request);
        }
        return $this->decorate($next($request), $request);
    }

    /**
     * Apply the mandatory security/no-store headers to ANY response and
     * return a new instance. Never redirects.
     *
     * The kernel error boundary and the composition-root safe boundary call
     * this directly, because an exception unwinding past handle() would
     * otherwise skip the headers entirely (review round 1, Important 6).
     */
    public function decorate(Response $response, Request $request): Response
    {
        $response = $response
            ->withHeader('Content-Security-Policy', $this->contentSecurityPolicy)
            ->withHeader('Referrer-Policy', $this->referrerPolicy)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Cache-Control', 'no-store');
        if ($request->isSecure()) {
            $response = $response->withHeader('Strict-Transport-Security', self::STRICT_TRANSPORT_SECURITY);
        }
        return $response;
    }

    /**
     * Strip residual control bytes from a query string before it is placed in
     * a Location header (defense in depth: parse_url() already neutralises
     * raw control characters and Response::withHeader refuses CR/LF).
     */
    private function sanitizeQueryString(string $queryString): string
    {
        return (string)preg_replace('/[\x00-\x1F\x7F]/', '', $queryString);
    }
}
