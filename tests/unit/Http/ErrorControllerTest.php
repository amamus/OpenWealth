<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\Request;
use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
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

    public function testRendererPathRendersContainedLayoutDocumentInBothLocales(): void
    {
        $root = dirname(__DIR__, 3);
        $template = $root . '/templates/error.php';
        $cases = [
            'de-DE' => ['Ein Fehler ist aufgetreten', 'Die Anfrage konnte nicht verarbeitet werden', 'Zum Inhalt springen'],
            'en-GB' => ['An error occurred', 'The request could not be processed', 'Skip to content'],
        ];
        foreach ($cases as $locale => [$title, $messageStart, $skipLabel]) {
            $translator = new Translator(new LocaleNegotiator($locale), $root . '/translations');
            $renderer = new ViewRenderer($root . '/templates', $translator);
            $controller = new ErrorController($translator, 500, $template, $renderer);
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
            $this->assertTrue(str_contains($body, '<!DOCTYPE html>'), "renderer path must render the layout document ({$locale})");
            $this->assertSame(1, substr_count($body, '<!DOCTYPE'), 'renderer path must produce ONE layout document, never a nested document');
            $this->assertSame(1, substr_count($body, '<html'), 'exactly one html element in the renderer document');
            $this->assertTrue(str_contains($body, '<html lang="' . $locale . '">'));
            $this->assertTrue(str_contains($body, '<main id="main-content" tabindex="-1">'));
            $this->assertSame(1, substr_count($body, '<h1>'), 'exactly one h1 must render');
            $this->assertTrue(str_contains($body, '<h1>' . $title . '</h1>'));
            $this->assertTrue(str_contains($body, $messageStart), "localized {$locale} error text must be rendered");
            $this->assertTrue(str_contains($body, $skipLabel), 'translation-backed skip link must render');

            // No diagnostics, paths, request data or secrets may leak.
            foreach (['/internal/secret/path', 'abc123', 'hunter2', 'raw-secret-body', 'Stack trace', 'stack trace', '.php on line', 'SELECT ', 'SQL', 'exception', 'Exception', 'RuntimeException'] as $forbidden) {
                $this->assertFalse(str_contains($body, $forbidden), "renderer error page must not disclose '{$forbidden}'");
            }
        }
    }

    public function testRendererPathEscapesDictionaryValues(): void
    {
        // Dictionary values containing markup must be escaped everywhere in
        // the renderer-path document, including the layout's own skip link.
        $dir = $this->tempDirWithDictionary("<?php\nreturn ['error.500.title' => '<script>alert(1)</script>', 'error.500.message' => '<b>bold</b>', 'navigation.skip_to_content' => 'Skip <b>now</b>'];\n");
        try {
            $root = dirname(__DIR__, 3);
            $translator = new Translator('de-DE', $dir);
            $renderer = new ViewRenderer($root . '/templates', $translator);
            $controller = new ErrorController($translator, 500, $root . '/templates/error.php', $renderer);
            $response = $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));

            $body = $response->body();
            $this->assertTrue(str_contains($body, '<main id="main-content"'), 'renderer path must be used');
            $this->assertFalse(str_contains($body, '<script>alert(1)</script>'), 'markup in dictionary values must be escaped');
            $this->assertTrue(str_contains($body, '&lt;script&gt;'), 'escaped entities must be present');
            $this->assertFalse(str_contains($body, '<b>bold</b>'));
            $this->assertFalse(str_contains($body, '<b>now</b>'), 'skip-link dictionary value must be escaped too');
        } finally {
            @unlink($dir . '/de/messages.php');
            @rmdir($dir . '/de');
            @rmdir($dir);
        }
    }

    public function testRendererPathFailurePropagatesContainedFixedMessage(): void
    {
        // A broken layout must surface only the fixed containment message —
        // never the underlying diagnostic — so composition-level fallbacks
        // can contain it without any leak.
        $root = sys_get_temp_dir() . '/ow_err_' . bin2hex(random_bytes(6));
        mkdir($root . '/templates', 0700, true);
        mkdir($root . '/translations/de', 0700, true);
        file_put_contents($root . '/templates/layout.php', "<?php\nthrow new \\RuntimeException('layout-canary-marker');\n");
        file_put_contents($root . '/templates/error.php', "<?php\n?> <p><?= htmlspecialchars(\$message, ENT_QUOTES, 'UTF-8') ?></p>\n");
        file_put_contents($root . '/translations/de/messages.php', "<?php\nreturn ['error.500.title' => 'T', 'error.500.message' => 'M', 'error.generic.title' => 'T', 'error.generic.message' => 'M', 'navigation.skip_to_content' => 'S'];\n");
        try {
            $translator = new Translator('de-DE', $root . '/translations');
            $renderer = new ViewRenderer($root . '/templates', $translator);
            $controller = new ErrorController($translator, 500, $root . '/templates/error.php', $renderer);
            $exception = null;
            try {
                $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));
            } catch (\Throwable $e) {
                $exception = $e;
            }
            $this->assertTrue($exception instanceof \RuntimeException, 'renderer failure must surface as RuntimeException');
            if ($exception instanceof \RuntimeException) {
                $this->assertSame('template rendering failed', $exception->getMessage(), 'only the fixed safe message may escape');
                $this->assertFalse(str_contains($exception->getMessage(), 'layout-canary-marker'), 'diagnostics must not leak');
            }
        } finally {
            @unlink($root . '/templates/layout.php');
            @unlink($root . '/templates/error.php');
            @unlink($root . '/translations/de/messages.php');
            @rmdir($root . '/templates');
            @rmdir($root . '/translations/de');
            @rmdir($root . '/translations');
            @rmdir($root);
        }
    }

    public function testLegacyPathPreservesCustomFullDocumentTemplateUntouched(): void
    {
        // Backward compatibility: a custom FULL-DOCUMENT templatePath must be
        // returned directly — never nested inside an injected shell, and no
        // localized shell content may be added around it.
        $root = dirname(__DIR__, 3);
        $dir = sys_get_temp_dir() . '/ow_custom_' . bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        $marker = 'custom-marker-' . bin2hex(random_bytes(4));
        file_put_contents(
            $dir . '/custom.php',
            "<?php\ndeclare(strict_types=1);\n?><!DOCTYPE html>\n<html lang=\"x-custom\">\n<head><meta charset=\"UTF-8\"><title>custom-title</title></head>\n<body><main><h1>custom-heading</h1><!-- {$marker} --><p>custom-body <?= htmlspecialchars(\$message, ENT_QUOTES, 'UTF-8') ?></p></main></body>\n</html>\n"
        );
        try {
            $controller = new ErrorController(new Translator('de-DE', $root . '/translations'), 500, $dir . '/custom.php');
            $response = $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));
            $body = $response->body();
            $this->assertSame(500, $response->status());
            $this->assertSame(1, substr_count($body, '<!DOCTYPE'), 'custom full document must not be nested inside an injected shell');
            $this->assertSame(1, substr_count($body, '<html'), 'exactly one html element must survive');
            $this->assertTrue(str_contains($body, $marker), 'custom template marker must be preserved');
            $this->assertTrue(str_contains($body, '<html lang="x-custom">'));
            $this->assertTrue(str_contains($body, '<h1>custom-heading</h1>'));
            $this->assertTrue(str_contains($body, 'Die Anfrage konnte nicht verarbeitet werden'), 'extracted variables must still reach the custom template');
            $this->assertFalse(str_contains($body, 'Ein Fehler ist aufgetreten'), 'no localized shell content may be injected around a custom template');
            $this->assertFalse(str_contains($body, 'id="main-content"'), 'no layout shell may be injected');
            $this->assertFalse(str_contains($body, 'href="#main-content"'), 'no skip link may be injected');
        } finally {
            @unlink($dir . '/custom.php');
            @rmdir($dir);
        }
    }

    public function testLegacyPathRendersDefaultErrorTemplateAsOnePreThreeC1Document(): void
    {
        // Regression pin: the default legacy error.php is ONE pre-3C1-style
        // document emitted by the template itself (no controller shell, no
        // layout markers), and the direct require raises no diagnostics.
        $root = dirname(__DIR__, 3);
        $controller = new ErrorController(new Translator('de-DE', $root . '/translations'), 500, $root . '/templates/error.php');
        $spyErrors = [];
        set_error_handler(static function (int $errno) use (&$spyErrors): bool {
            $spyErrors[] = $errno;
            return true;
        });
        try {
            $response = $controller(Request::fromGlobals(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], ''));
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $spyErrors, 'legacy direct require must not raise diagnostics');
        $body = $response->body();
        $this->assertSame(500, $response->status());
        $this->assertSame(1, substr_count($body, '<!DOCTYPE'), 'exactly one document');
        $this->assertSame(1, substr_count($body, '<html'), 'exactly one html element');
        $this->assertTrue(str_contains($body, '<html lang="de-DE">'));
        $this->assertTrue(str_contains($body, '<meta charset="UTF-8">'));
        $this->assertTrue(str_contains($body, '<meta name="viewport" content="width=device-width, initial-scale=1">'));
        $this->assertTrue(str_contains($body, '<title>Ein Fehler ist aufgetreten</title>'));
        $this->assertTrue(str_contains($body, '<main>'));
        $this->assertSame(1, substr_count($body, '<h1>'), 'exactly one h1');
        $this->assertTrue(str_contains($body, '<h1>Ein Fehler ist aufgetreten</h1>'));
        $this->assertTrue(str_contains($body, 'Die Anfrage konnte nicht verarbeitet werden'));
        $this->assertFalse(str_contains($body, 'id="main-content"'), 'legacy document must not carry layout markers');
        $this->assertFalse(str_contains($body, 'href="#main-content"'), 'legacy document must not carry the layout skip link');
    }

    public function testLegacyTemplateOutsideObjectContextEmitsFullDocumentWithoutDiagnostics(): void
    {
        // The pre-3C1 bootstrap rendered templates from a STATIC closure (no
        // $this at all). The dual-context check in error.php must not raise
        // undefined-$this diagnostics there and must still emit the full
        // legacy document.
        $root = dirname(__DIR__, 3);
        $spyErrors = [];
        set_error_handler(static function (int $errno) use (&$spyErrors): bool {
            $spyErrors[] = $errno;
            return true;
        });
        try {
            $render = static function (string $template, array $vars): string {
                extract($vars, EXTR_SKIP);
                ob_start();
                require $template;
                return (string) ob_get_clean();
            };
            $translator = new Translator('de-DE', $root . '/translations');
            $body = $render($root . '/templates/error.php', [
                'status' => 500,
                'title' => $translator->trans('error.500.title'),
                'message' => $translator->trans('error.500.message'),
                'locale' => $translator->locale(),
            ]);
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $spyErrors, 'no undefined-$this or other diagnostics outside object context');
        $this->assertSame(1, substr_count($body, '<!DOCTYPE'), 'full legacy document must be emitted outside object context');
        $this->assertTrue(str_contains($body, '<h1>Ein Fehler ist aufgetreten</h1>'));
        $this->assertTrue(str_contains($body, 'Die Anfrage konnte nicht verarbeitet werden'));
    }

    private function tempDirWithDictionary(string $content): string
    {
        $dir = sys_get_temp_dir() . '/ow_i18n_' . bin2hex(random_bytes(6));
        mkdir($dir . '/de', 0700, true);
        file_put_contents($dir . '/de/messages.php', $content);
        return $dir;
    }
}
