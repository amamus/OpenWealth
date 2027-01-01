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
        $this->assertSame('https://localhost/dashboard', $response->headers()['Location'] ?? null);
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
