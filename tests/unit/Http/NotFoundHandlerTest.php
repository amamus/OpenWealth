<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\NotFoundHandler;
use OpenWealth\Http\Request;
use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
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

    public function testRendererPathRenders404LayoutDocumentInBothLocales(): void
    {
        $root = dirname(__DIR__, 3);
        $negotiator = new LocaleNegotiator('de-DE');
        $translator = new Translator($negotiator, $root . '/translations');
        $renderer = new ViewRenderer($root . '/templates', $translator);
        // Optional third constructor argument; two-argument construction above
        // remains valid and unchanged.
        $handler = new NotFoundHandler($translator, $root . '/templates/error.php', $renderer);
        $request = Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/missing'], [], [], '');

        $response = $handler($request);
        $this->assertSame(404, $response->status());
        $this->assertSame('text/html; charset=UTF-8', $response->headers()['Content-Type'] ?? null);
        $body = $response->body();
        $this->assertTrue(str_contains($body, '<!DOCTYPE html>'), 'renderer path must render the layout document');
        $this->assertTrue(str_contains($body, '<html lang="de-DE">'));
        $this->assertTrue(str_contains($body, '<main id="main-content" tabindex="-1">'));
        $this->assertSame(1, substr_count($body, '<h1>'), 'exactly one h1 must render');
        $this->assertTrue(str_contains($body, '<h1>Seite nicht gefunden</h1>'));
        $this->assertTrue(str_contains($body, 'Die angeforderte Seite existiert nicht oder wurde verschoben.'));
        $this->assertTrue(str_contains($body, 'Zum Inhalt springen'));

        $negotiator->beginRequest('en-GB');
        $response = $handler($request);
        $this->assertSame(404, $response->status());
        $this->assertTrue(str_contains($response->body(), '<html lang="en-GB">'));
        $this->assertTrue(str_contains($response->body(), '<h1>Page not found</h1>'));
        $this->assertTrue(str_contains($response->body(), 'Skip to content'));
    }
}
