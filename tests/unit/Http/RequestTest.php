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

    public function testQueryStringExposesTheRawQueryForRedirects(): void
    {
        $request = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard?x=1&lang=de'], [], [], '');
        $this->assertSame('x=1&lang=de', $request->queryString());

        $noQuery = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard'], [], [], '');
        $this->assertSame('', $noQuery->queryString());

        $root = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], '');
        $this->assertSame('', $root->queryString());
    }

    public function testWithBodyReturnsANewInstanceWithTheDecodedBody(): void
    {
        $original = Request::fromGlobals(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/calculate?x=1'],
            ['x' => '1'],
            ['old' => 'form'],
            '{"a":1}'
        );
        $changed = $original->withBody(['a' => 1]);

        $this->assertTrue($changed !== $original, 'withBody must be immutable');
        $this->assertSame(['old' => 'form'], $original->body(), 'original body must be unchanged');
        $this->assertSame(['a' => 1], $changed->body());
        $this->assertSame('{"a":1}', $changed->rawBody(), 'raw body must be preserved');
        $this->assertSame('POST', $changed->method());
        $this->assertSame('/calculate', $changed->path());
        $this->assertSame('x=1', $changed->queryString());
        $this->assertSame('1', $changed->query('x'));
    }
}
