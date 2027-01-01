<?php
declare(strict_types=1);

namespace OpenWealth\Application\Controller;

use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Safe, localized error responses (M2 Task 1).
 *
 * The controller never receives the underlying exception, so production
 * responses cannot disclose stack traces, SQL, internal paths, secrets or
 * financial snapshots. All output is context-encoded (htmlspecialchars) by
 * the template; all text comes from the external translation dictionaries.
 * Status-specific keys fall back to the generic error keys.
 */
final class ErrorController
{
    public function __construct(
        private readonly Translator $translator,
        private readonly int $status = 500,
        private readonly string $templatePath = '',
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

        $status = $this->status;
        $locale = $this->translator->locale();
        extract(['status' => $status, 'title' => $title, 'message' => $message, 'locale' => $locale], EXTR_SKIP);
        ob_start();
        require $this->templatePath;
        $body = (string)ob_get_clean();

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
