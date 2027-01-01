<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Tests\Framework\TestCase;

final class SecurityHeadersMiddlewareTest extends TestCase
{
    public function testSecurityHeadersAndNoStoreArePresent(): void
    {
        $middleware = new SecurityHeadersMiddleware($this->config());
        $response = $middleware->handle(
            $this->request('/', true),
            static fn(Request $request): Response => new Response(200, ['Content-Type' => 'text/html'], 'ok')
        );

        $this->assertSame(200, $response->status());
        $headers = $response->headers();
        $this->assertSame('text/html', $headers['Content-Type'] ?? null, 'existing headers must be preserved');

        $csp = $headers['Content-Security-Policy'] ?? '';
        $this->assertTrue(str_contains($csp, "default-src 'self'"), 'CSP must restrict sources to self: ' . $csp);
        $this->assertTrue(str_contains($csp, "frame-ancestors 'none'"), 'CSP must contain frame-ancestors: ' . $csp);
        $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('DENY', $headers['X-Frame-Options'] ?? null);
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null, 'private responses must never be cached');
        $this->assertTrue(isset($headers['Strict-Transport-Security']), 'HSTS must be set on secure requests');
    }

    public function testNoStoreOverridesAnyHandlerCachePolicy(): void
    {
        $middleware = new SecurityHeadersMiddleware($this->config());
        $response = $middleware->handle(
            $this->request('/', true),
            static fn(Request $request): Response => new Response(200, ['Cache-Control' => 'max-age=3600'], 'ok')
        );
        $this->assertSame('no-store', $response->headers()['Cache-Control'] ?? null, 'no-store must win on private responses');
    }

    public function testHttpsEnforcementRedirectsInsecureRequestsToTheCanonicalHost(): void
    {
        $middleware = new SecurityHeadersMiddleware($this->config());
        $calls = 0;
        $next = static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, [], 'ok');
        };

        // Insecure request: 308 redirect to the CONFIGURED canonical host.
        // A forged Host header must never influence the redirect target.
        $request = Request::fromGlobals(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard?x=1', 'HTTP_HOST' => 'evil.example', 'REMOTE_ADDR' => '203.0.113.7'],
            [],
            [],
            ''
        );
        $response = $middleware->handle($request, $next);
        $this->assertSame(308, $response->status());
        // Minor 2 (declared fix, fix round 1): the redirect preserves the
        // original query string; the forged Host header still never influences
        // the target (configured canonical host only).
        $this->assertSame('https://localhost/dashboard?x=1', $response->headers()['Location'] ?? null);
        $this->assertSame(0, $calls, 'insecure requests must not reach the application');
        $this->assertSame('no-store', $response->headers()['Cache-Control'] ?? null);
        $this->assertTrue(isset($response->headers()['Content-Security-Policy']));

        // Secure request: passes through.
        $response = $middleware->handle($this->request('/dashboard', true), $next);
        $this->assertSame(200, $response->status());
        $this->assertSame(1, $calls);

        // HTTPS enforcement disabled (local development): no redirect.
        $devMiddleware = new SecurityHeadersMiddleware($this->config(['security' => ['force_https' => false]]));
        $response = $devMiddleware->handle($this->request('/dashboard', false), $next);
        $this->assertSame(200, $response->status());
        $this->assertSame(2, $calls);
    }

    public function testHttpsRedirectPreservesQueryStringSafely(): void
    {
        $middleware = new SecurityHeadersMiddleware($this->config());
        $calls = 0;
        $next = static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, [], 'ok');
        };

        // Minor 2 (declared, fixed in fix round 1): the redirect must preserve
        // the original query string so locale/mode input is not dropped.
        $request = Request::fromGlobals(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard?x=1&lang=de', 'REMOTE_ADDR' => '203.0.113.7'],
            ['x' => '1', 'lang' => 'de'],
            [],
            ''
        );
        $response = $middleware->handle($request, $next);
        $this->assertSame(308, $response->status());
        $this->assertSame('https://localhost/dashboard?x=1&lang=de', $response->headers()['Location'] ?? null);
        $this->assertSame(0, $calls);

        // Control characters in the URI must never reach the Location header
        // as raw bytes (header-injection safety). PHP's parse_url already
        // neutralises raw control characters to '_' and Response::withHeader
        // refuses CR/LF outright; the middleware additionally strips any
        // residual control bytes from the query string.
        $hostile = Request::fromGlobals(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/dash?x=1\r\nX-Injected: yes", 'REMOTE_ADDR' => '203.0.113.7'],
            [],
            [],
            ''
        );
        $response = $middleware->handle($hostile, $next);
        $location = $response->headers()['Location'] ?? '';
        $this->assertSame(308, $response->status());
        $this->assertFalse(str_contains($location, "\r"), 'Location must not contain a raw CR byte');
        $this->assertFalse(str_contains($location, "\n"), 'Location must not contain a raw LF byte');
        $this->assertTrue(str_starts_with($location, 'https://localhost/dash?'), 'redirect must keep path and query: ' . $location);
        $this->assertTrue(str_contains($location, 'x=1'), 'query data must be preserved in sanitized form');
    }

    public function testDecorateAppliesMandatoryHeadersWithoutRedirecting(): void
    {
        $middleware = new SecurityHeadersMiddleware($this->config());
        // decorate() is used by the error boundary: headers are added even for
        // insecure requests, without turning the error into a redirect.
        $insecure = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '203.0.113.7'], [], [], '');
        $response = $middleware->decorate(new Response(500, ['Content-Type' => 'text/html'], 'error'), $insecure);
        $this->assertSame(500, $response->status());
        $this->assertFalse(isset($response->headers()['Location']), 'decorate must not redirect');
        $this->assertSame('no-store', $response->headers()['Cache-Control'] ?? null);
        $this->assertSame('nosniff', $response->headers()['X-Content-Type-Options'] ?? null);
        $this->assertTrue(isset($response->headers()['Content-Security-Policy']));
        $this->assertSame('text/html', $response->headers()['Content-Type'] ?? null);
    }

    /** @param array<string, mixed> $override @return array<string, mixed> */
    private function config(array $override = []): array
    {
        return array_replace_recursive([
            'app' => ['canonical_host' => 'localhost'],
            'security' => [
                'force_https' => true,
                'content_security_policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
                'referrer_policy' => 'no-referrer',
            ],
        ], $override);
    }

    private function request(string $uri, bool $secure): Request
    {
        $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'REMOTE_ADDR' => '203.0.113.7'];
        if ($secure) {
            $server['HTTPS'] = 'on';
        }
        return Request::fromGlobals($server, [], [], '');
    }
}
