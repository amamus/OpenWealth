<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Explicit method/path router (M2 Task 1; fix round 2 ADR-0011 adds matched-
 * route workload metadata).
 *
 * Only explicitly registered method+path pairs dispatch. Unknown paths
 * return 404 and known paths with an unsupported method return 405 (with an
 * Allow header) — in both cases WITHOUT invoking the hook or any handler, so
 * unknown/wrong-method requests are never workload-classified. Route matching
 * happens first; an optional before-handler hook (used by the front controller
 * for matched-route descriptor validation and CSRF) runs after matching and
 * before the controller, and a Response returned by the hook short-circuits
 * dispatch. The hook receives the request plus the MATCHED route's
 * RouteWorkload metadata (fix round 2, ADR-0011); hooks declaring only the
 * request parameter remain compatible.
 *
 * JSON rejections carry the stable technical code plus, when a translator is
 * wired, the localized dictionary message (fix round 1, Important 8).
 */
final class Router
{
    /** @var array<string, array<string, array{handler: callable, workload: RouteWorkload}>> path => (method => route) */
    private array $routes = [];

    public function __construct(
        private readonly ?NotFoundHandler $notFoundHandler = null,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function add(string $method, string $path, callable $handler, ?RouteWorkload $workload = null): void
    {
        $method = strtoupper(trim($method));
        if ($method === '') {
            throw new \InvalidArgumentException('route method must not be empty');
        }
        if (!str_starts_with($path, '/')) {
            throw new \InvalidArgumentException('route path must start with /');
        }
        $this->routes[$path][$method] = [
            'handler' => $handler,
            // Explicit matched-route metadata; absent means UNCLASSIFIED — a
            // distinct state the production validation hook rejects before the
            // controller (fix round 3, Risk B / ADR-0011 amendment). Legacy
            // direct dispatch without the hook remains compatible.
            'workload' => $workload ?? RouteWorkload::unclassified(),
        ];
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

        $route = $handlers[$method];
        if ($beforeHandler !== null) {
            // Matching first: the hook (descriptor validation, then CSRF)
            // runs only for MATCHED routes and receives their explicit
            // metadata — unknown/wrong-method requests never reach it.
            $result = $beforeHandler($request, $route['workload']);
            if ($result instanceof Response) {
                return $result;
            }
        }

        $response = ($route['handler'])($request);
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
