<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\Request;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

final class ErrorControllerTest extends TestCase
{
    public function testProductionErrorsDoNotDiscloseDiagnostics(): void
    {
        $root = dirname(__DIR__, 3);
        $template = $root . '/templates/error.php';

        foreach (['de-DE' => 'Die Anfrage konnte nicht verarbeitet werden', 'en-GB' => 'The request could not be processed'] as $locale => $expectedText) {
            $controller = new ErrorController(new Translator($locale, $root . '/translations'), 500, $template);
            // A request path that must never be reflected into the error page.
            $request = Request::fromGlobals(
                ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/internal/secret/path?token=abc123', 'REMOTE_ADDR' => '203.0.113.7'],
                ['token' => 'abc123'],
                ['password' => 'hunter2'],
                'raw-secret-body'
            );
            $response = $controller($request);

            $this->assertSame(500, $response->status());
            $this->assertSame('text/html; charset=UTF-8', $response->headers()['Content-Type'] ?? null);
            $body = $response->body();
            $this->assertTrue(str_contains($body, $expectedText), "localized {$locale} error text must be rendered");

            // No diagnostics, paths, request data or secrets may leak.
            foreach (['/internal/secret/path', 'abc123', 'hunter2', 'raw-secret-body', 'Stack trace', 'stack trace', '.php on line', 'SELECT ', 'SQL', 'exception', 'Exception'] as $forbidden) {
                $this->assertFalse(str_contains($body, $forbidden), "error page must not disclose '{$forbidden}'");
            }
            // Fix round 1 (Important 8): no hardcoded user-facing template
            // text may remain — all text comes from the external dictionaries.
            $this->assertFalse(str_contains($body, 'Status:'), 'hardcoded template text must be removed');
        }
    }

    public function testErrorOutputIsContextEncoded(): void
    {
        // A dictionary value containing markup must be escaped in the page.
        $dir = $this->tempDirWithDictionary("<?php\nreturn ['error.500.title' => '<script>alert(1)</script>', 'error.500.message' => '<b>bold</b>'];\n");
        try {
            $controller = new ErrorController(new Translator('de-DE', $dir), 500, dirname(__DIR__, 3) . '/templates/error.php');
            $response = $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));

            $body = $response->body();
            $this->assertFalse(str_contains($body, '<script>alert(1)</script>'), 'markup in dictionary values must be escaped');
            $this->assertTrue(str_contains($body, '&lt;script&gt;'), 'escaped entities must be present');
            $this->assertFalse(str_contains($body, '<b>bold</b>'));
        } finally {
            @unlink($dir . '/de/messages.php');
            @rmdir($dir . '/de');
            @rmdir($dir);
        }
    }

    public function testUnknownStatusFallsBackToGenericErrorText(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = new ErrorController(new Translator('en-GB', $root . '/translations'), 503, $root . '/templates/error.php');
        $response = $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));
        $this->assertSame(503, $response->status());
        $this->assertTrue(str_contains($response->body(), 'The request could not be processed'), 'generic fallback text must be used');
    }

    private function tempDirWithDictionary(string $content): string
    {
        $dir = sys_get_temp_dir() . '/ow_i18n_' . bin2hex(random_bytes(6));
        mkdir($dir . '/de', 0700, true);
        file_put_contents($dir . '/de/messages.php', $content);
        return $dir;
    }
}
