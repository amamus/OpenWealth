<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Slice 3C2 focused local-assets smoke tests (STATIC evidence only — these
 * are file/markup/mathematics checks, NOT real-browser or WCAG certification;
 * controller-led manual evidence is the separate 3D activity).
 *
 * Covers: local asset files, exact root-relative layout links to existing
 * readable local targets, mobile-first/min-width/dark/color-scheme/focus/
 * skip-link/reduced-motion CSS markers, computed WCAG contrast ratios,
 * preserved .htaccess/CSP serving rules, and the deferred progressive
 * slider-only JavaScript without network/storage/eval/HTML-injection APIs.
 */
final class LocalAssetsTest extends TestCase
{
    public function testLocalAssetFilesExistReadableAndInsidePublicRoot(): void
    {
        $public = $this->publicDir();
        $publicReal = realpath($public);
        $this->assertTrue(is_string($publicReal), 'public dir must resolve');
        foreach (['app.css', 'theme.css', 'app.js'] as $name) {
            $path = $public . '/assets/' . $name;
            $this->assertTrue(is_file($path), "public/assets/{$name} must exist");
            $this->assertTrue(is_readable($path), "public/assets/{$name} must be readable");
            $real = realpath($path);
            $this->assertTrue(is_string($real) && str_starts_with($real, $publicReal . DIRECTORY_SEPARATOR), "{$name} must live inside the public root");
            $this->assertTrue(filesize($path) > 0, "{$name} must not be empty");
        }
    }

    public function testLayoutRendersExactRootRelativeLinksToExistingLocalFiles(): void
    {
        $renderer = $this->renderer();
        $body = $renderer->render('layout.php', [
            'title' => 'T',
            'heading' => 'H',
            'contentTemplate' => 'error.php',
            'contentVariables' => ['message' => 'M'],
        ]);

        // Exact root-relative links; the script is deferred.
        $this->assertTrue(str_contains($body, '<link rel="stylesheet" href="/assets/theme.css">'));
        $this->assertTrue(str_contains($body, '<link rel="stylesheet" href="/assets/app.css">'));
        $this->assertTrue(str_contains($body, '<script src="/assets/app.js" defer></script>'));
        $this->assertSame(2, substr_count($body, '<link'), 'exactly the two local stylesheets');
        $this->assertSame(1, substr_count($body, '<script'), 'exactly the one deferred local script');

        // No external or protocol-relative URL, no inline style/script.
        $this->assertSame(0, preg_match('~(href|src)="(?:https?:)?//~i', $body), 'no external/protocol-relative URL');
        $this->assertSame(0, substr_count($body, '<style'), 'no inline style element');
        $this->assertSame(0, preg_match('~\sstyle\s*=~i', $body), 'no inline style attribute');

        // Every linked root-relative target exists as a readable local file
        // inside the public root.
        $publicReal = realpath($this->publicDir());
        $this->assertTrue(is_string($publicReal));
        $linkCount = preg_match_all('~(href|src)="(/[^"]*)"~', $body, $matches);
        $this->assertSame(3, $linkCount, 'three root-relative asset references');
        foreach ($matches[2] as $url) {
            $path = $this->publicDir() . $url;
            $this->assertTrue(is_file($path) && is_readable($path), "linked target {$url} must exist and be readable");
            $real = realpath($path);
            $this->assertTrue(is_string($real) && str_starts_with($real, $publicReal . DIRECTORY_SEPARATOR), "{$url} must stay inside public");
        }
    }

    public function testCssIsMobileFirstResponsiveDarkAndKeyboardFocusVisible(): void
    {
        $app = $this->readAsset('app.css');
        $theme = $this->readAsset('theme.css');

        // Mobile-first with a min-width enhancement media query.
        $this->assertTrue(str_contains($app, '@media (min-width:'), 'min-width enhancement query required');
        // Light/dark via color-scheme and the user-agent preference.
        $this->assertTrue(str_contains($theme, 'color-scheme'), 'color-scheme required');
        $this->assertTrue(str_contains($theme, 'prefers-color-scheme: dark'), 'dark scheme must follow the user agent');
        // Visible keyboard focus and a skip link that appears on focus.
        $this->assertTrue(str_contains($app, ':focus-visible'), 'visible :focus-visible outlines required');
        $this->assertTrue(str_contains($app, 'a[href="#main-content"]'), 'skip link rule required');
        $this->assertTrue(str_contains($app, 'a[href="#main-content"]:focus-visible'), 'skip link must become visible on keyboard focus');
        // Reduced-motion handling present (no animation is used; the guard
        // covers any future transition).
        $this->assertTrue(str_contains($app, 'prefers-reduced-motion'), 'reduced-motion handling required');

        // No external imports or URLs in either stylesheet.
        foreach (['app.css' => $app, 'theme.css' => $theme] as $name => $css) {
            $this->assertFalse(str_contains($css, '@import'), "{$name} must not import anything");
            $this->assertFalse(str_contains($css, 'http://'), "{$name} must not reference external URLs");
            $this->assertFalse(str_contains($css, 'https://'), "{$name} must not reference external URLs");
            $this->assertFalse(str_contains($css, 'expression('), "{$name} must not use legacy expressions");
        }
    }

    public function testComputedContrastRatiosMeetThresholds(): void
    {
        // Static mathematical evidence (WCAG relative-luminance formula),
        // computed from the actual theme.css values — not a browser claim.
        $theme = $this->readAsset('theme.css');
        $light = $this->themeVariables($theme, false);
        $dark = $this->themeVariables($theme, true);

        foreach (['light' => $light, 'dark' => $dark] as $scheme => $vars) {
            foreach (['color-text', 'color-link', 'color-focus-outline', 'color-bg'] as $name) {
                $this->assertTrue(isset($vars[$name]), "{$scheme} theme must define --{$name}");
            }
            // Normal text (body text and links) on background: >= 4.5:1.
            foreach (['color-text', 'color-link'] as $fg) {
                $ratio = $this->contrastRatio($vars[$fg], $vars['color-bg']);
                $this->assertTrue($ratio >= 4.5, "{$scheme} --{$fg} on --color-bg contrast " . round($ratio, 2) . ':1 must be >= 4.5:1');
            }
            // Focus indicator on background: >= 3:1.
            $ratio = $this->contrastRatio($vars['color-focus-outline'], $vars['color-bg']);
            $this->assertTrue($ratio >= 3.0, "{$scheme} --color-focus-outline on --color-bg contrast " . round($ratio, 2) . ':1 must be >= 3:1');
        }
    }

    public function testAssetServingAndCspRulesArePreserved(): void
    {
        $root = $this->projectRoot();
        $htaccess = (string) file_get_contents($root . '/public/.htaccess');
        $this->assertTrue(str_contains($htaccess, 'RewriteCond %{REQUEST_FILENAME} !-f'), 'existing public files must keep being served directly');
        $config = (string) file_get_contents($root . '/config/app.php');
        $this->assertTrue(str_contains($config, "default-src 'self'"), 'default CSP must keep allowing self-hosted assets');
    }

    public function testJsIsDeferredProgressiveSliderSyncWithoutForbiddenApis(): void
    {
        $js = $this->readAsset('app.js');

        // Progressive enhancement hooks matching the slider partial.
        foreach (['data-slider-field', 'data-slider-range', 'data-slider-number'] as $hook) {
            $this->assertTrue(str_contains($js, $hook), "app.js must reference {$hook}");
        }
        $this->assertTrue(str_contains($js, 'addEventListener'), 'JS must use addEventListener (no inline handlers)');
        $this->assertTrue(str_contains($js, 'input'), 'JS must synchronize on input events');

        // Forbidden network/storage/eval/HTML-injection/calculation APIs.
        foreach ([
            'fetch(', 'XMLHttpRequest', 'WebSocket', 'sendBeacon', 'eval(', 'new Function',
            'innerHTML', 'outerHTML', 'document.write', 'document.cookie', 'localStorage',
            'sessionStorage', 'indexedDB', 'import(', 'require(', 'http://', 'https://', 'Math.',
        ] as $forbidden) {
            $this->assertFalse(str_contains($js, $forbidden), "app.js must not contain '{$forbidden}'");
        }
    }

    private function renderer(): ViewRenderer
    {
        return new ViewRenderer(
            $this->projectRoot() . '/templates',
            new Translator(new LocaleNegotiator('de-DE'), $this->projectRoot() . '/translations')
        );
    }

    private function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function publicDir(): string
    {
        return $this->projectRoot() . '/public';
    }

    private function readAsset(string $name): string
    {
        $path = $this->publicDir() . '/assets/' . $name;
        $this->assertTrue(is_file($path) && is_readable($path), "public/assets/{$name} must exist and be readable");
        $contents = file_get_contents($path);
        $this->assertTrue(is_string($contents) && $contents !== '', "public/assets/{$name} must not be empty");
        return $contents;
    }

    /** @return array<string, string> custom property name => hex color */
    private function themeVariables(string $css, bool $dark): array
    {
        $pattern = $dark
            ? '/@media[^{]*prefers-color-scheme\s*:\s*dark[^{]*\{\s*:root\s*\{([^}]*)\}/s'
            : '/:root\s*\{([^}]*)\}/s';
        $this->assertSame(1, preg_match($pattern, $css, $m), ($dark ? 'dark' : 'light') . ' :root block must exist');
        preg_match_all('/--([a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})\s*;/', $m[1], $pairs, PREG_SET_ORDER);
        $vars = [];
        foreach ($pairs as $pair) {
            $vars[$pair[1]] = $pair[2];
        }
        return $vars;
    }

    private function relativeLuminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channel = static function (int $v): float {
            $c = $v / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $channel(hexdec(substr($hex, 0, 2)))
            + 0.7152 * $channel(hexdec(substr($hex, 2, 2)))
            + 0.0722 * $channel(hexdec(substr($hex, 4, 2)));
    }

    private function contrastRatio(string $a, string $b): float
    {
        $la = $this->relativeLuminance($a);
        $lb = $this->relativeLuminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}
