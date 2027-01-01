<?php
declare(strict_types=1);

namespace OpenWealth\Application\Controller;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Safe, localized error responses (M2 Task 1; renderer path added in M2 Task 3
 * slice 3C1).
 *
 * The controller never receives the underlying exception, so production
 * responses cannot disclose stack traces, SQL, internal paths, secrets or
 * financial snapshots. All text comes from the external translation
 * dictionaries; status-specific keys fall back to the generic error keys.
 *
 * Construction stays backward compatible: the OPTIONAL fourth argument is a
 * shared ViewRenderer rooted at the templates directory. When present, the
 * error document is rendered through it as layout.php plus the error.php
 * content partial (one h1 from the layout, escaped message paragraph, skip
 * link, main landmark). When absent, the EXACT pre-3C1 legacy behavior is
 * retained: the template at templatePath is required directly and its output
 * is returned untouched — custom full-document templates pass through
 * unchanged and no shell is injected. The bundled templates/error.php emits
 * its original full document in that direct context and only the escaped
 * message partial when rendered as layout content inside a ViewRenderer
 * (context detected via isset($this)/instanceof, which raises no
 * diagnostics). Renderer failures propagate as the fixed containment message
 * so composition-level fallbacks (safeErrorResponse branch chain, run()
 * boundary) contain them without any diagnostic leak.
 */
final class ErrorController
{
    public function __construct(
        private readonly Translator $translator,
        private readonly int $status = 500,
        private readonly string $templatePath = '',
        private readonly ?ViewRenderer $renderer = null,
    ) {
        if ($status < 400 || $status > 599) {
            throw new \InvalidArgumentException('error status must be a 4xx or 5xx code');
        }
        if ($templatePath === '' || !is_file($templatePath)) {
            throw new \InvalidArgumentException('error template is missing');
        }
    }

    public function __invoke(Request $request): Response
    {
        $title = $this->translate("error.{$this->status}.title", 'error.generic.title');
        $message = $this->translate("error.{$this->status}.message", 'error.generic.message');

        if ($this->renderer instanceof ViewRenderer) {
            // Renderer path: one shared contained renderer, layout plus the
            // error content partial. The renderer must be rooted at the
            // templates directory containing layout.php and error.php.
            $body = $this->renderer->render('layout.php', [
                'title' => $title,
                'heading' => $title,
                'locale' => $this->translator->locale(),
                'contentTemplate' => 'error.php',
                'contentVariables' => ['message' => $message],
            ]);

            return new Response($this->status, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
        }

        // Legacy path (no renderer): exact pre-3C1 behavior for direct
        // consumers — the template is required directly and its output is
        // returned untouched. Custom full-document templates pass through
        // unchanged; no shell is injected around an arbitrary templatePath.
        $status = $this->status;
        $locale = $this->translator->locale();
        extract(['status' => $status, 'title' => $title, 'message' => $message, 'locale' => $locale], EXTR_SKIP);
        ob_start();
        require $this->templatePath;
        $body = (string) ob_get_clean();

        return new Response($this->status, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    }

    private function translate(string $key, string $fallbackKey): string
    {
        try {
            return $this->translator->trans($key);
        } catch (\RuntimeException) {
            return $this->translator->trans($fallbackKey);
        }
    }
}
