<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\Response;
use OpenWealth\Tests\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testWithHeaderReturnsANewInstanceAndLeavesTheOriginalUntouched(): void
    {
        $original = new Response(200, ['Content-Type' => 'text/plain'], 'body');
        $changed = $original->withHeader('X-Test', 'yes');

        $this->assertTrue($changed !== $original, 'withHeader must be immutable');
        $this->assertSame(['Content-Type' => 'text/plain'], $original->headers(), 'original headers must be unchanged');
        $this->assertSame(['Content-Type' => 'text/plain', 'X-Test' => 'yes'], $changed->headers());
        $this->assertSame(200, $changed->status());
        $this->assertSame('body', $changed->body());
    }

    public function testWithHeaderReplacesAnExistingHeaderAndChains(): void
    {
        $response = (new Response(404, ['Allow' => 'GET'], ''))
            ->withHeader('Allow', 'GET, POST')
            ->withHeader('Retry-After', '30');

        $this->assertSame(['Allow' => 'GET, POST', 'Retry-After' => '30'], $response->headers());
        $this->assertSame(404, $response->status());
    }
}
