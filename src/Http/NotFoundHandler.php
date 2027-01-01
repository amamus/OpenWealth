<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Renders the localized 404 page for unknown routes. Composes the application
 * error controller with status 404 so error rendering stays in one place.
 */
final class NotFoundHandler
{
    private readonly ErrorController $errorController;

    public function __construct(Translator $translator, string $templatePath)
    {
        $this->errorController = new ErrorController($translator, 404, $templatePath);
    }

    public function __invoke(Request $request): Response
    {
        return ($this->errorController)($request);
    }
}
