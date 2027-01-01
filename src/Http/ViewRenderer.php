<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Minimal contained template renderer (M2 Task 3 slice 3B).
 *
 * Accepts a template root and the SHARED Translator/LocaleNegotiator graph —
 * it creates no second locale, session or state API: trans()/locale()
 * delegate to the same Translator at render time, so switching the
 * negotiator's beginRequest() between de-DE and en-GB changes the next
 * render's lang/text without reconstructing the renderer, without mutating
 * input variables, and without requiring a session.
 *
 * render() accepts only existing readable template files inside the
 * configured root (including relative partials/... paths). Absolute paths,
 * backslashes, null bytes, empty or ".." segments, missing/non-file/
 * unreadable targets, and symlink/realpath escapes outside the root are
 * rejected with fixed safe InvalidArgumentException messages that never
 * reflect the requested path. Variables are extracted with EXTR_SKIP so they
 * can never overwrite renderer locals. Output buffers opened during render
 * are cleaned on EVERY Throwable path and no partial output ever leaks.
 * InvalidArgumentException is the fixed-safe contract-rejection channel
 * (renderer and partials only ever throw it with fixed literal messages) and
 * propagates unchanged after cleanup; every other Throwable is contained
 * behind the fixed message "template rendering failed" — the original
 * throwable is deliberately NOT chained, so no diagnostic text (paths,
 * markers, raw warnings) can reach the caller.
 *
 * Templates run in this method's scope ($this = the renderer) and must call
 * escape() for every dynamic text/attribute value at the correct HTML
 * context. render() returns the intended markup, not an escaped document.
 */
final class ViewRenderer
{
    private readonly string $root;

    public function __construct(string $templateRoot, private readonly Translator $translator)
    {
        $root = realpath($templateRoot);
        if ($root === false || !is_dir($root)) {
            throw new \InvalidArgumentException('template root must be an existing directory');
        }
        $this->root = $root;
    }

    /**
     * Render a relative template path inside the configured root.
     *
     * @param array<string, mixed> $variables extracted with EXTR_SKIP
     */
    public function render(string $template, array $variables = []): string
    {
        $path = $this->resolveTemplate($template);
        $level = ob_get_level();
        ob_start();
        try {
            extract($variables, EXTR_SKIP);
            require $path;
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            if ($e instanceof \InvalidArgumentException) {
                // Fixed-safe contract rejection (fixed literal messages only).
                throw $e;
            }
            throw new \RuntimeException('template rendering failed');
        }
        $output = '';
        while (ob_get_level() > $level) {
            $output = (string) ob_get_clean() . $output;
        }
        return $output;
    }

    /** UTF-8 htmlspecialchars with ENT_QUOTES and ENT_SUBSTITUTE. */
    public function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Delegate to the SAME shared Translator at render time. */
    public function trans(string $key): string
    {
        return $this->translator->trans($key);
    }

    /** Delegate to the SAME shared LocaleNegotiator at render time. */
    public function locale(): string
    {
        return $this->translator->locale();
    }

    /**
     * Resolve a relative template path to a readable file inside the root.
     * All rejections use fixed messages that never reflect the input path.
     */
    private function resolveTemplate(string $template): string
    {
        if ($template === '' || str_contains($template, "\0") || str_contains($template, '\\')) {
            throw new \InvalidArgumentException('invalid template path');
        }
        if (str_starts_with($template, '/') || preg_match('/^[A-Za-z]:/', $template) === 1) {
            throw new \InvalidArgumentException('template path must be relative');
        }
        foreach (explode('/', $template) as $segment) {
            if ($segment === '' || $segment === '..') {
                throw new \InvalidArgumentException('invalid template path');
            }
        }
        $real = realpath($this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $template));
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new \InvalidArgumentException('template not found or not readable');
        }
        if (!str_starts_with($real, $this->root . DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('template outside root');
        }
        return $real;
    }
}
