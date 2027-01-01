<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Slice 3B primary target: minimal contained ViewRenderer plus the reusable
 * chart-table and slider-field partials (task-3b-addendum contract).
 *
 * Renderer API under test: __construct(templateRoot, shared Translator),
 * render(relativeTemplate, variables): string, escape(string): string,
 * trans(key): string, locale(): string. Templates run in the renderer's
 * method scope ($this = renderer) and must escape every dynamic value.
 *
 * Partial variable contracts (documented here and in the partial docblocks):
 * - partials/chart-table.php: captionKey (string translation key),
 *   columnKeys (list<string> translation keys, <th scope="col">), rows
 *   (list<array{labelKey: string, cells: list<string>}>, <th scope="row">
 *   plus one escaped <td> per cell). Text comes from the external de/en
 *   dictionaries via the shared Translator at render time; cells are
 *   caller-formatted display strings. No hardcoded user-facing text.
 * - partials/slider-field.php: id (string base; range id "{id}-range",
 *   number id "{id}-number", label id "{id}-label"), labelKey (string
 *   translation key for the visible <label for="{id}-number">), rangeName
 *   and numberName (string submitted names, must differ), min/max/step/value
 *   (int|float, identical on both inputs). The range carries
 *   aria-labelledby="{id}-label"; range preview and authoritative number
 *   field have distinct submitted names.
 */
final class ViewRendererTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testReusablePartialTemplatesExist(): void
    {
        // Clean behavioral RED before implementation: the reusable partials
        // must exist at their production paths (smoke pin for 3C consumers).
        $templates = $this->templatesRoot();
        $this->assertTrue(is_file($templates . '/partials/chart-table.php'), 'chart-table partial must exist');
        $this->assertTrue(is_file($templates . '/partials/slider-field.php'), 'slider-field partial must exist');
    }

    public function testRenderReturnsIntendedMarkupWithEscapedVariables(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $output = $renderer->render('plain.php', ['name' => 'Ana & <b>Co</b>']);
        // render returns intended markup, NOT an escaped whole document…
        $this->assertTrue(str_contains($output, '<!--plain-fixture-->'));
        $this->assertTrue(str_contains($output, '<p class="greeting">'));
        // …while every dynamic value is escaped at its HTML context.
        $this->assertTrue(str_contains($output, 'Ana &amp; &lt;b&gt;Co&lt;/b&gt;'));
        $this->assertFalse(str_contains($output, '<b>Co</b>'), 'injected markup must not survive raw');
    }

    public function testRenderAcceptsRelativeSubdirectoryPaths(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $output = $renderer->render('sub/nested.php');
        $this->assertTrue(str_contains($output, '<!--nested-fixture-->'));
        $this->assertTrue(str_contains($output, '<span>nested</span>'));
    }

    public function testRenderExtractsVariablesWithExtrSkip(): void
    {
        $outside = $this->tempRoot(['injected.php' => '<?php echo "INJECTED-MARKER";']);
        try {
            $injected = $outside . '/injected.php';
            $renderer = $this->renderer($this->fixtureRoot());
            // Variable keys colliding with renderer locals must not overwrite
            // them (EXTR_SKIP): the resolved template path stays authoritative.
            $output = $renderer->render('plain.php', [
                'name' => 'ok',
                'path' => $injected,
                'template' => $injected,
                'variables' => 'x',
                'level' => 99,
                'output' => 'x',
            ]);
            $this->assertTrue(str_contains($output, '<!--plain-fixture-->'));
            $this->assertTrue(str_contains($output, '>ok</p>'));
            $this->assertFalse(str_contains($output, 'INJECTED-MARKER'), 'EXTR_SKIP must keep the resolved path authoritative');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testEscapeUsesUtf8EntQuotesAndEntSubstitute(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', $renderer->escape('<script>alert("x")</script>'));
        $this->assertSame('it&#039;s', $renderer->escape("it's"));
        $this->assertSame('a &amp; b', $renderer->escape('a & b'));
        $substituted = $renderer->escape("bad\xFF\xFEbytes");
        $this->assertTrue($substituted !== '', 'invalid UTF-8 must be substituted, not dropped');
        $this->assertTrue(str_contains($substituted, "\u{FFFD}"), 'ENT_SUBSTITUTE must emit U+FFFD');
        $this->assertFalse(str_contains($substituted, "\xFF"), 'raw invalid bytes must not survive');
    }

    public function testRenderRejectsAbsoluteAndTraversalPaths(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $this->assertRenderRejected($renderer, '/etc/passwd', 'template path must be relative');
        $this->assertRenderRejected($renderer, 'C:/windows/win.ini', 'template path must be relative');
        $this->assertRenderRejected($renderer, '../outside.php', 'invalid template path');
        $this->assertRenderRejected($renderer, 'sub/../../outside.php', 'invalid template path');
        $this->assertRenderRejected($renderer, '..\\outside.php', 'invalid template path');
        $this->assertRenderRejected($renderer, 'sub//nested.php', 'invalid template path');
        $this->assertRenderRejected($renderer, '', 'invalid template path');
    }

    public function testRenderRejectsNullByteMissingNonFileAndUnreadableTargets(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $this->assertRenderRejected($renderer, "plain.php\0.php", 'invalid template path');
        $this->assertRenderRejected($renderer, 'missing.php', 'template not found or not readable');
        $this->assertRenderRejected($renderer, 'sub', 'template not found or not readable');

        $root = $this->tempRoot(['unreadable.php' => '<?php echo "x";']);
        try {
            $file = $root . '/unreadable.php';
            $this->assertTrue(chmod($file, 0000), 'chmod fixture must succeed');
            clearstatcache(true);
            $this->assertFalse(is_readable($file), 'fixture must actually be unreadable');
            $this->assertRenderRejected($this->renderer($root), 'unreadable.php', 'template not found or not readable');
        } finally {
            @chmod($root . '/unreadable.php', 0600);
            $this->cleanupTempDirs();
        }
    }

    public function testRenderRejectsSymlinkEscapeOutsideRoot(): void
    {
        $outside = $this->tempRoot(['outside.php' => '<?php echo "outside-marker";']);
        $root = $this->tempRoot(['inside.php' => '<?php echo "inside";']);
        try {
            $this->assertTrue(symlink($outside . '/outside.php', $root . '/link.php'), 'symlink fixture must be created');
            clearstatcache(true);
            $this->assertRenderRejected($this->renderer($root), 'link.php', 'template outside root');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testRenderAcceptsSymlinkInsideRoot(): void
    {
        $root = $this->tempRoot(['target.php' => '<?php echo "inside-marker";']);
        try {
            $this->assertTrue(symlink($root . '/target.php', $root . '/alias.php'), 'symlink fixture must be created');
            clearstatcache(true);
            $output = $this->renderer($root)->render('alias.php');
            $this->assertTrue(str_contains($output, 'inside-marker'), 'in-root symlinks remain renderable');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testConstructorRejectsInvalidTemplateRoot(): void
    {
        $translator = new Translator(new LocaleNegotiator('de-DE'), $this->translationsDir());
        foreach (['/nonexistent-view-root-xyz', $this->fixtureRoot() . '/plain.php'] as $root) {
            try {
                new ViewRenderer($root, $translator);
                $this->fail('invalid template root must be rejected: ' . $root);
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('template root must be an existing directory', $e->getMessage());
            }
        }
    }

    public function testRenderCleansBuffersAndDoesNotLeakOnThrowingTemplate(): void
    {
        $renderer = $this->renderer($this->fixtureRoot());
        $level = ob_get_level();
        ob_start();
        $exception = null;
        try {
            $renderer->render('throwing.php', []);
        } catch (\Throwable $e) {
            $exception = $e;
        }
        $leaked = ob_get_clean();
        $this->assertSame($level, ob_get_level(), 'every buffer opened during render must be cleaned');
        $this->assertTrue($exception instanceof \RuntimeException, 'a throwing template must surface as RuntimeException');
        if ($exception instanceof \RuntimeException) {
            $this->assertSame('template rendering failed', $exception->getMessage(), 'only a fixed safe message may escape');
            $this->assertFalse(str_contains($exception->getMessage(), 'fixture-diagnostic-marker'), 'diagnostics must not leak');
            $this->assertFalse(str_contains($exception->getMessage(), 'throwing.php'), 'paths must not leak');
        }
        $this->assertSame('', $leaked, 'no partial output may leak into the outer buffer');
    }

    public function testLocaleSwitchingChangesRenderedLangAndTextOnNextRender(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');
        $renderer = new ViewRenderer($this->fixtureRoot(), new Translator($negotiator, $this->translationsDir()));
        $variables = ['name' => 'Ana & <b>Co</b>', 'canonical' => '{"a":1,"b":"<x>"}'];
        $snapshot = $variables;

        $this->assertSame(PHP_SESSION_NONE, session_status(), 'rendering must not require a session');
        $this->assertSame('de-DE', $renderer->locale());
        $de = $renderer->render('locale-page.php', $variables);
        $this->assertTrue(str_contains($de, 'lang="de-DE"'));
        $this->assertTrue(str_contains($de, '<h1>Willkommen bei OpenWealth</h1>'));
        $this->assertTrue(str_contains($de, 'Ana &amp; &lt;b&gt;Co&lt;/b&gt;'));
        $this->assertTrue(str_contains($de, '{&quot;a&quot;:1,&quot;b&quot;:&quot;&lt;x&gt;&quot;}'));
        $this->assertSame(PHP_SESSION_NONE, session_status());

        // Switch the SHARED negotiator; the same renderer instance and the
        // same input variables must render the new locale on the next render.
        $negotiator->beginRequest('en-GB');
        $this->assertSame('en-GB', $renderer->locale());
        $this->assertSame('Welcome to OpenWealth', $renderer->trans('route.home.heading'));
        $en = $renderer->render('locale-page.php', $variables);
        $this->assertTrue(str_contains($en, 'lang="en-GB"'));
        $this->assertTrue(str_contains($en, '<h1>Welcome to OpenWealth</h1>'));
        $this->assertFalse(str_contains($en, 'Willkommen'), 'previous-locale text must not persist');
        $this->assertTrue(str_contains($en, 'Ana &amp; &lt;b&gt;Co&lt;/b&gt;'), 'input variables survive the switch');
        $this->assertSame($snapshot, $variables, 'render must not mutate input variables');
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testChartTableRendersTabularAlternativeWithScopedHeadersAndEscapedCells(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        $output = $renderer->render('partials/chart-table.php', $this->chartVariables());

        // A real table alternative, independent of colour and JavaScript.
        $this->assertSame(1, substr_count($output, '<table>'));
        $this->assertSame(1, substr_count($output, '</table>'));
        $this->assertSame(1, substr_count($output, '<caption>'));
        $this->assertSame(2, substr_count($output, '<th scope="col">'));
        $this->assertSame(2, substr_count($output, '<th scope="row">'));
        $this->assertSame(4, substr_count($output, '<td>'));
        $this->assertFalse(str_contains($output, '<script'));
        $this->assertSame(0, preg_match('/style\s*=/i', $output), 'no inline styles/colour dependence');
        $this->assertSame(0, preg_match('/\bcolor\s*:/i', $output));

        // Caption, column headers and row labels come from the dictionaries.
        $this->assertTrue(str_contains($output, '<caption>Willkommen bei OpenWealth</caption>'));
        $this->assertTrue(str_contains($output, '<th scope="col">Sprache</th>'));
        $this->assertTrue(str_contains($output, '<th scope="col">Deutsch</th>'));
        $this->assertTrue(str_contains($output, '<th scope="row">Englisch</th>'));
        $this->assertTrue(str_contains($output, '<th scope="row">Seite nicht gefunden</th>'));

        // Every cell is escaped; malicious values cannot break out.
        $this->assertTrue(str_contains($output, '<td>1 &amp; &lt;2&gt;</td>'));
        $this->assertTrue(str_contains($output, '<td>&lt;script&gt;alert(1)&lt;/script&gt;</td>'));
        $this->assertTrue(str_contains($output, '<td>x&quot; onmouseover=&quot;alert(1)</td>'));
        $this->assertFalse(str_contains($output, '<script>'));
        $this->assertFalse(str_contains($output, '" onmouseover='), 'raw attribute breakout must not survive');
    }

    public function testChartTableLabelsComeFromDictionaryKeysNotHardcodedText(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        $variables = $this->chartVariables();
        $first = $renderer->render('partials/chart-table.php', $variables);
        $this->assertTrue(str_contains($first, '<caption>' . $renderer->trans('route.home.heading') . '</caption>'));

        $variables['captionKey'] = 'error.500.title';
        $variables['columnKeys'] = ['locale.en-GB', 'navigation.language_switch'];
        $second = $renderer->render('partials/chart-table.php', $variables);
        $this->assertTrue(str_contains($second, '<caption>' . $renderer->trans('error.500.title') . '</caption>'));
        $this->assertTrue(str_contains($second, '<th scope="col">' . $renderer->trans('locale.en-GB') . '</th>'));
        $this->assertFalse(str_contains($second, '<caption>' . $renderer->trans('route.home.heading') . '</caption>'), 'labels must follow the passed keys, not hardcoded text');
    }

    public function testChartTableLocaleSwitchingChangesRenderedTextWithSameVariables(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');
        $renderer = new ViewRenderer($this->templatesRoot(), new Translator($negotiator, $this->translationsDir()));
        $variables = $this->chartVariables();
        $snapshot = $variables;

        $de = $renderer->render('partials/chart-table.php', $variables);
        $this->assertTrue(str_contains($de, '<caption>Willkommen bei OpenWealth</caption>'));
        $this->assertTrue(str_contains($de, '<th scope="col">Sprache</th>'));

        $negotiator->beginRequest('en-GB');
        $en = $renderer->render('partials/chart-table.php', $variables);
        $this->assertTrue(str_contains($en, '<caption>Welcome to OpenWealth</caption>'));
        $this->assertTrue(str_contains($en, '<th scope="col">Language</th>'));
        $this->assertTrue(str_contains($en, '<th scope="col">German</th>'));
        $this->assertTrue(str_contains($en, '<th scope="row">English</th>'));
        $this->assertTrue(str_contains($en, '<th scope="row">Page not found</th>'));
        $this->assertFalse(str_contains($en, 'Willkommen'));
        $this->assertSame($snapshot, $variables, 'chart variables must survive the locale switch unchanged');
        $this->assertSame(PHP_SESSION_NONE, session_status());
        // Data cells are locale-independent display strings and stay identical.
        $this->assertTrue(str_contains($en, '<td>1 &amp; &lt;2&gt;</td>'));
    }

    public function testSliderFieldPairsRangeWithExactNumberInputAndDistinctNames(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        $output = $renderer->render('partials/slider-field.php', $this->sliderVariables());

        $this->assertSame(1, substr_count($output, '<input type="range"'));
        $this->assertSame(1, substr_count($output, '<input type="number"'));
        // Both inputs carry the SAME min/max/step/value contract.
        $this->assertSame(2, substr_count($output, 'min="0"'));
        $this->assertSame(2, substr_count($output, 'max="100"'));
        $this->assertSame(2, substr_count($output, 'step="5"'));
        $this->assertSame(2, substr_count($output, 'value="40"'));

        // Programmatic label matches the NUMERICAL input id.
        $this->assertSame(1, preg_match('/<label id="([^"]+)" for="([^"]+)">/', $output, $label));
        $this->assertSame('rate-label', $label[1]);
        $this->assertSame('rate-number', $label[2]);
        $this->assertTrue(str_contains($output, 'id="rate-number"'));
        $this->assertTrue(str_contains($output, 'id="rate-range"'));
        $this->assertTrue(str_contains($output, 'for="rate-number">Der Zinssatz liegt außerhalb des erlaubten Bereichs.</label>'));

        // The range has an accessible name via labelledby pointing at the label.
        $this->assertSame(1, preg_match('/<input type="range"[^>]*>/', $output, $range));
        $this->assertTrue(str_contains($range[0], 'aria-labelledby="rate-label"'));

        // Range preview and authoritative number field submit distinct names.
        $this->assertSame(1, preg_match('/<input type="range"[^>]*name="([^"]+)"/', $output, $rangeName));
        $this->assertSame(1, preg_match('/<input type="number"[^>]*name="([^"]+)"/', $output, $numberName));
        $this->assertSame('rate_preview', $rangeName[1]);
        $this->assertSame('rate', $numberName[1]);
        $this->assertTrue($rangeName[1] !== $numberName[1], 'submitted names must be distinct');
    }

    public function testSliderFieldEscapesEveryIdNameLabelAndValueAttribute(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        $variables = $this->sliderVariables();
        $variables['id'] = 'x"><script>alert(1)</script>';
        $variables['rangeName'] = 'r" autofocus onfocus="alert(1)';
        $variables['numberName'] = 'n"><img src=x onerror=alert(1)>';
        $output = $renderer->render('partials/slider-field.php', $variables);

        $this->assertFalse(str_contains($output, '<script>'), 'id breakout must be escaped');
        $this->assertFalse(str_contains($output, '<img'), 'name breakout must be escaped');
        $this->assertFalse(str_contains($output, '" autofocus'), 'raw attribute breakout must not survive');
        $this->assertFalse(str_contains($output, '"><img'));
        $this->assertTrue(str_contains($output, '&quot;'));
        $this->assertTrue(str_contains($output, '&lt;script&gt;'));
        $this->assertTrue(str_contains($output, '&lt;img src=x onerror=alert(1)&gt;'));
        // The dictionary label text still renders, escaped.
        $this->assertTrue(str_contains($output, 'Der Zinssatz liegt außerhalb des erlaubten Bereichs.'));
    }

    public function testSliderFieldRejectsAmbiguousSubmittedNames(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        $variables = $this->sliderVariables();
        $variables['rangeName'] = 'rate';
        $variables['numberName'] = 'rate';
        try {
            $renderer->render('partials/slider-field.php', $variables);
            $this->fail('identical submitted names must be rejected');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('range and number submitted names must differ', $e->getMessage());
        }
    }

    public function testSliderFieldRejectsNonNumericBoundsAndRendersFloats(): void
    {
        $renderer = $this->renderer($this->templatesRoot());
        foreach (['min', 'max', 'step', 'value'] as $key) {
            $variables = $this->sliderVariables();
            $variables[$key] = 'not-a-number';
            try {
                $renderer->render('partials/slider-field.php', $variables);
                $this->fail("non-numeric {$key} must be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('slider bounds must be integers or floats', $e->getMessage());
            }
        }
        $variables = $this->sliderVariables();
        $variables['min'] = 0.0;
        $variables['max'] = 1.0;
        $variables['step'] = 0.5;
        $variables['value'] = 0.5;
        $output = $renderer->render('partials/slider-field.php', $variables);
        $this->assertSame(2, substr_count($output, 'step="0.5"'));
        $this->assertSame(2, substr_count($output, 'value="0.5"'));
    }

    public function testSliderFieldLocaleSwitchingChangesLabelWithSameVariables(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');
        $renderer = new ViewRenderer($this->templatesRoot(), new Translator($negotiator, $this->translationsDir()));
        $variables = $this->sliderVariables();
        $snapshot = $variables;

        $de = $renderer->render('partials/slider-field.php', $variables);
        $this->assertTrue(str_contains($de, 'Der Zinssatz liegt außerhalb des erlaubten Bereichs.'));

        $negotiator->beginRequest('en-GB');
        $en = $renderer->render('partials/slider-field.php', $variables);
        $this->assertTrue(str_contains($en, 'The rate is outside the allowed range.'));
        $this->assertFalse(str_contains($en, 'Der Zinssatz'));
        $this->assertSame($snapshot, $variables, 'slider variables must survive the locale switch unchanged');
        $this->assertSame(PHP_SESSION_NONE, session_status());
        // The numerical contract is locale-independent.
        $this->assertSame(2, substr_count($en, 'value="40"'));
    }

    private function renderer(string $root): ViewRenderer
    {
        return new ViewRenderer($root, new Translator(new LocaleNegotiator('de-DE'), $this->translationsDir()));
    }

    private function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function translationsDir(): string
    {
        return $this->projectRoot() . '/translations';
    }

    private function templatesRoot(): string
    {
        return $this->projectRoot() . '/templates';
    }

    private function fixtureRoot(): string
    {
        return __DIR__ . '/Fixtures/views';
    }

    /**
     * @return array{captionKey: string, columnKeys: list<string>, rows: list<array{labelKey: string, cells: list<string>}>}
     */
    private function chartVariables(): array
    {
        return [
            'captionKey' => 'route.home.heading',
            'columnKeys' => ['navigation.language', 'locale.de-DE'],
            'rows' => [
                ['labelKey' => 'locale.en-GB', 'cells' => ['1 & <2>', 'x" onmouseover="alert(1)']],
                ['labelKey' => 'error.404.title', 'cells' => ['<script>alert(1)</script>', 'plain']],
            ],
        ];
    }

    /** @return array<string, int|string> */
    private function sliderVariables(): array
    {
        return [
            'id' => 'rate',
            'labelKey' => 'workload.rate_out_of_range',
            'rangeName' => 'rate_preview',
            'numberName' => 'rate',
            'min' => 0,
            'max' => 100,
            'step' => 5,
            'value' => 40,
        ];
    }

    private function assertRenderRejected(ViewRenderer $renderer, string $template, string $expectedMessage): void
    {
        try {
            $renderer->render($template, []);
            $this->fail('template must be rejected: ' . $template);
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($expectedMessage, $e->getMessage(), 'rejection reason for ' . $template);
        }
    }

    /** @param array<string, string> $files name => contents */
    private function tempRoot(array $files): string
    {
        $root = sys_get_temp_dir() . '/ow_view_' . bin2hex(random_bytes(6));
        mkdir($root, 0700, true);
        foreach ($files as $name => $contents) {
            $path = $root . '/' . $name;
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($path, $contents);
        }
        $this->tempDirs[] = $root;
        return $root;
    }

    private function cleanupTempDirs(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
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
