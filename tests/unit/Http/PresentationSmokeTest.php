<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Tests\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/src/bootstrap.php';

use function OpenWealth\safeErrorResponse;

/**
 * Slice 3C1 presentation smoke tests for the safe outer error boundary:
 * the shared-renderer document when the renderer is safely available, and
 * the unchanged last-resort fallback when rendering fails. Direct function
 * calls only — no legacy session/pipeline harness is invoked or extended.
 */
final class PresentationSmokeTest extends TestCase
{
    public function testSafeErrorResponseRendersSharedRendererDocumentWithHeaders(): void
    {
        $root = dirname(__DIR__, 3);
        $response = safeErrorResponse(
            $root,
            null,
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'on', 'HTTP_ACCEPT_LANGUAGE' => 'en-GB', 'REMOTE_ADDR' => '203.0.113.7'],
            [],
            [],
            ''
        );

        $this->assertSame(500, $response->status());
        $headers = $response->headers();
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
        $this->assertSame('DENY', $headers['X-Frame-Options'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('max-age=31536000', $headers['Strict-Transport-Security'] ?? null, 'HSTS on secure requests');

        $body = $response->body();
        $this->assertTrue(str_contains($body, '<!DOCTYPE html>'), 'renderer path must render the layout document');
        $this->assertTrue(str_contains($body, '<html lang="en-GB">'), 'header locale must drive the renderer document');
        $this->assertTrue(str_contains($body, '<main id="main-content" tabindex="-1">'));
        $this->assertSame(1, substr_count($body, '<h1>'), 'exactly one h1 must render');
        $this->assertTrue(str_contains($body, 'An error occurred'));
        $this->assertTrue(str_contains($body, 'The request could not be processed'));
        $this->assertTrue(str_contains($body, 'Skip to content'));
        foreach (['RuntimeException', 'hash', '.php on line', 'Stack trace', '203.0.113.7'] as $forbidden) {
            $this->assertFalse(str_contains($body, $forbidden), "safe error must not disclose '{$forbidden}'");
        }
    }

    public function testSafeErrorResponseRendererFailureReachesLastResortWithoutLeaks(): void
    {
        // A project whose layout template fails must still produce the
        // empty last-resort response with the complete fixed header set —
        // never a recursive uncontained error or a diagnostic leak.
        $root = $this->tempProjectRoot([
            'config/app.php' => '<?php return ["app" => ["default_locale" => "de-DE", "canonical_host" => "localhost"], "security" => ["force_https" => false]];',
            'translations/de/messages.php' => '<?php return ["error.500.title" => "T", "error.500.message" => "M", "error.generic.title" => "T", "error.generic.message" => "M", "navigation.skip_to_content" => "S"];',
            'templates/layout.php' => "<?php\nthrow new \\RuntimeException('layout-canary-marker');\n",
            'templates/error.php' => "<?php\n?><p><?= htmlspecialchars(\$message, ENT_QUOTES, 'UTF-8') ?></p>\n",
        ]);
        try {
            $response = safeErrorResponse(
                $root,
                null,
                ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'on'],
                [],
                [],
                ''
            );

            $this->assertSame(500, $response->status());
            $this->assertSame('', $response->body(), 'renderer failure must reach the empty last-resort body');
            $headers = $response->headers();
            $this->assertSame("default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'", $headers['Content-Security-Policy'] ?? null);
            $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
            $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
            $this->assertSame('DENY', $headers['X-Frame-Options'] ?? null);
            $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
            $this->assertSame('max-age=31536000', $headers['Strict-Transport-Security'] ?? null, 'HSTS on secure requests');
            $this->assertFalse(str_contains((string) json_encode($headers), 'layout-canary-marker'), 'no diagnostic may leak into headers');
            $this->assertFalse(str_contains((string) json_encode($headers), $root), 'no path may leak into headers');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testSafeErrorResponseLastResortWithoutAnyProjectFiles(): void
    {
        // Control pinning the pre-3C1 last-resort behavior at unit level: a
        // nonexistent project root must still yield the empty body with the
        // complete fixed header set (HSTS only on secure requests).
        $root = sys_get_temp_dir() . '/ow_smoke_missing_' . bin2hex(random_bytes(6));

        $secure = safeErrorResponse($root, null, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'on'], [], [], '');
        $this->assertSame(500, $secure->status());
        $this->assertSame('', $secure->body());
        $headers = $secure->headers();
        $this->assertSame("default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'", $headers['Content-Security-Policy'] ?? null);
        $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('DENY', $headers['X-Frame-Options'] ?? null);
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
        $this->assertSame('max-age=31536000', $headers['Strict-Transport-Security'] ?? null);

        $insecure = safeErrorResponse($root, null, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTPS' => 'off'], [], [], '');
        $this->assertSame(500, $insecure->status());
        $this->assertSame('', $insecure->body());
        $this->assertFalse(isset($insecure->headers()['Strict-Transport-Security']), 'HSTS must not be emitted on insecure requests');
    }

    /** @param array<string, string> $files relative path => contents */
    private function tempProjectRoot(array $files): string
    {
        $root = sys_get_temp_dir() . '/ow_smoke_' . bin2hex(random_bytes(6));
        mkdir($root, 0700, true);
        foreach ($files as $name => $contents) {
            $path = $root . '/' . $name;
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($path, $contents);
        }
        return $root;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
