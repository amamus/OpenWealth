<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Renders the localized 404 page for unknown routes. Composes the application
 * error controller with status 404 so error rendering stays in one place.
 *
 * The OPTIONAL third constructor argument is the shared ViewRenderer (slice
 * 3C1): when present, production 404s render through the same contained
 * layout path as every other error document. Two-argument construction remains
 * valid and keeps the legacy direct-consumer behavior.
 */
final class NotFoundHandler
{
    private readonly ErrorController $errorController;

    public function __construct(Translator $translator, string $templatePath, ?ViewRenderer $renderer = null)
    {
        $this->errorController = new ErrorController($translator, 404, $templatePath, $renderer);
    }

    public function __invoke(Request $request): Response
    {
        return ($this->errorController)($request);
    }
}
