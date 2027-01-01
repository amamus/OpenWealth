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
 *
 * Containment contract while a template renders (slice 3B hardening):
 * - Path-resolution rejections happen before any buffer or error handler is
 *   installed and keep their fixed InvalidArgumentException messages.
 * - During require, ONLY the allowlisted fixed partial-contract messages in
 *   CONTRACT_REJECTION_MESSAGES propagate unchanged; every other Throwable —
 *   including arbitrary InvalidArgumentException instances whose messages
 *   could carry paths or canaries — is contained behind the fixed message
 *   "template rendering failed". The original throwable is deliberately NOT
 *   chained, so no diagnostic text can reach the caller.
 * - Unsuppressed warnings/notices/deprecations (user or native) during
 *   require are converted to the same fixed containment by a temporary error
 *   handler, so no raw warning text, errstr or path is emitted and no
 *   partial output survives. Diagnostics suppressed with @ (or masked out of
 *   error_reporting) are returned to PHP's normal handler untouched, so
 *   @-suppression keeps working.
 * - The error handler active before render() is restored in finally on
 *   success and on every Throwable path. Templates must not install or
 *   remove error handlers of their own while rendering.
 *
 * Templates run in this method's scope ($this = the renderer) and must call
 * escape() for every dynamic text/attribute value at the correct HTML
 * context. render() returns the intended markup, not an escaped document.
 */
final class ViewRenderer
{
    private readonly string $root;

    /**
     * Fixed partial-contract rejection messages allowed to propagate out of
     * render() unchanged. Every other throwable raised while a template
     * renders is contained behind "template rendering failed". Keep this
     * list in sync with the partials' validation messages — the slider
     * rejection tests pin the agreement end to end.
     */
    private const CONTRACT_REJECTION_MESSAGES = [
        'slider id, label key and submitted names must be strings',
        'range and number submitted names must differ',
        'slider bounds must be integers or floats',
    ];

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
        set_error_handler(self::containDiagnostic(...));
        try {
            extract($variables, EXTR_SKIP);
            require $path;
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            if ($e instanceof \InvalidArgumentException
                && in_array($e->getMessage(), self::CONTRACT_REJECTION_MESSAGES, true)
            ) {
                // Allowlisted fixed partial-contract rejection only.
                throw $e;
            }
            throw new \RuntimeException('template rendering failed');
        } finally {
            restore_error_handler();
        }
        $output = '';
        while (ob_get_level() > $level) {
            $output = (string) ob_get_clean() . $output;
        }
        return $output;
    }

    /**
     * Temporary error handler installed while a template renders: any
     * UNSUPPRESSED diagnostic that reaches it (warning/notice/deprecation,
     * user or native) becomes the same fixed containment failure, so no raw
     * warning text, errstr or path can reach the caller and no partial
     * output survives. Diagnostics suppressed with @ (or masked out of
     * error_reporting) are returned to PHP's normal handler untouched, so
     * @-suppression keeps working. $message is deliberately never used: the
     * diagnostic text must not leak into the containment failure.
     */
    private static function containDiagnostic(int $errorLevel, string $message): bool
    {
        if (!(error_reporting() & $errorLevel)) {
            return false;
        }
        throw new \RuntimeException('template rendering failed');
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
