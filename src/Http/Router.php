<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Explicit method/path router (M2 Task 1).
 *
 * Only explicitly registered method+path pairs dispatch. Unknown paths
 * return 404 and known paths with an unsupported method return 405 (with an
 * Allow header) — in both cases without invoking any handler. Route matching
 * happens first; an optional before-handler hook (used by the front
 * controller for CSRF) runs after matching and before the controller, and a
 * Response returned by the hook short-circuits dispatch.
 *
 * JSON rejections carry the stable technical code plus, when a translator is
 * wired, the localized dictionary message (fix round 1, Important 8).
 */
final class Router
{
    /** @var array<string, array<string, callable>> path => (method => handler) */
    private array $routes = [];

    public function __construct(
        private readonly ?NotFoundHandler $notFoundHandler = null,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function add(string $method, string $path, callable $handler): void
    {
        $method = strtoupper(trim($method));
        if ($method === '') {
            throw new \InvalidArgumentException('route method must not be empty');
        }
        if (!str_starts_with($path, '/')) {
            throw new \InvalidArgumentException('route path must start with /');
        }
        $this->routes[$path][$method] = $handler;
    }

    public function dispatch(Request $request, ?callable $beforeHandler = null): Response
    {
        $path = $request->path();
        $method = $request->method();

        if (!isset($this->routes[$path])) {
            return $this->notFound($request);
        }
        $handlers = $this->routes[$path];
        if (!isset($handlers[$method])) {
            return ErrorResponse::localized(405, 'http.method_not_allowed', $this->translator, [
                'Allow' => implode(', ', array_keys($handlers)),
            ]);
        }

        if ($beforeHandler !== null) {
            $result = $beforeHandler($request);
            if ($result instanceof Response) {
                return $result;
            }
        }

        $response = $handlers[$method]($request);
        if (!$response instanceof Response) {
            throw new \UnexpectedValueException('route handlers must return an OpenWealth\\Http\\Response');
        }
        return $response;
    }

    private function notFound(Request $request): Response
    {
        if ($this->notFoundHandler !== null) {
            return ($this->notFoundHandler)($request);
        }
        return ErrorResponse::localized(404, 'http.not_found', $this->translator);
    }
}
