<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\NotFoundHandler;
use OpenWealth\Http\Request;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

final class NotFoundHandlerTest extends TestCase
{
    public function testNotFoundReturnsLocalized404InBothLocales(): void
    {
        $root = dirname(__DIR__, 3);
        $request = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/missing'], [], [], '');

        $de = new NotFoundHandler(new Translator('de-DE', $root . '/translations'), $root . '/templates/error.php');
        $response = $de($request);
        $this->assertSame(404, $response->status());
        $this->assertSame('text/html; charset=UTF-8', $response->headers()['Content-Type'] ?? null);
        $this->assertTrue(str_contains($response->body(), 'Seite nicht gefunden'), 'German 404 text must be rendered');

        $en = new NotFoundHandler(new Translator('en-GB', $root . '/translations'), $root . '/templates/error.php');
        $response = $en($request);
        $this->assertSame(404, $response->status());
        $this->assertTrue(str_contains($response->body(), 'Page not found'), 'English 404 text must be rendered');
    }
}
