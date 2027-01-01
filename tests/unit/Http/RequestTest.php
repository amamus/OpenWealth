<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\Request;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Covers the Request accessors introduced in slice 1C (query, isSecure).
 * method/path were driven by the slice 1A session tests; body, rawBody,
 * remoteAddr and header by the slice 1B workload tests.
 */
final class RequestTest extends TestCase
{
    public function testQueryReturnsStringValueOrDefault(): void
    {
        $request = Request::fromGlobals(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/search?q=wealth&lang=de'],
            ['q' => 'wealth', 'lang' => 'de', 'filter' => ['a', 'b'], 'empty' => ''],
            [],
            ''
        );
        $this->assertSame('wealth', $request->query('q'));
        $this->assertSame('de', $request->query('lang'));
        $this->assertSame('', $request->query('empty'));
        $this->assertNull($request->query('missing'));
        $this->assertSame('fallback', $request->query('missing', 'fallback'));
        // Non-string query values (arrays) never leak through as strings.
        $this->assertNull($request->query('filter'));
        $this->assertSame('fallback', $request->query('filter', 'fallback'));
    }

    public function testIsSecureReflectsTheServerEnvironment(): void
    {
        $secure = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'on'], [], [], '');
        $this->assertTrue($secure->isSecure());

        $securePort = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'SERVER_PORT' => '443'], [], [], '');
        $this->assertTrue($securePort->isSecure());

        $insecure = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'off'], [], [], '');
        $this->assertFalse($insecure->isSecure());

        $plain = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], '');
        $this->assertFalse($plain->isSecure());

        $emptyHttps = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => ''], [], [], '');
        $this->assertFalse($emptyHttps->isSecure());
    }
}
