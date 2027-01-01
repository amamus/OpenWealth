<?php
declare(strict_types=1);

namespace OpenWealth;

require_once __DIR__ . '/autoload.php';

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Kernel;
use OpenWealth\Http\Middleware\CsrfMiddleware;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Middleware\SessionMiddleware;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;
use OpenWealth\Http\NotFoundHandler;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\Router;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Security\WorkloadCounterStore;
use OpenWealth\Infrastructure\Session\SessionConfig;

/**
 * Composition root (M2 Task 1). Order: config/autoload/error handling →
 * session initialisation → security headers → request limits → workload
 * admission → router with CSRF before-handler hook → controller.
 */

/**
 * Load the application configuration, merging the gitignored
 * config/local.php override when present.
 *
 * @return array<string, mixed>
 */
function config(string $projectRoot): array
{
    $path = $projectRoot . '/config/app.php';
    if (!is_file($path)) {
        throw new \RuntimeException('configuration file is missing');
    }
    $config = require $path;
    if (!is_array($config)) {
        throw new \RuntimeException('configuration must return an array');
    }
    $local = $projectRoot . '/config/local.php';
    if (is_file($local)) {
        $override = require $local;
        if (is_array($override)) {
            $config = array_replace_recursive($config, $override);
        }
    }
    return $config;
}

/**
 * Build the kernel. Initialises the native session first (fail closed on
 * unsafe configuration), then composes the pipeline. Task 1 default routes:
 * GET / (localized home) and POST /logout (destroys the session). All route
 * text comes from the translation dictionaries.
 *
 * @param array<string, mixed> $config
 * @param null|callable(Router, Translator): void $registerRoutes optional additional routes (tests)
 */
function createKernel(array $config, string $projectRoot, ?callable $registerRoutes = null): Kernel
{
    $sessionConfig = SessionConfig::fromArray($config, $projectRoot, $projectRoot . '/public');
    $sessionConfig->apply();

    $app = is_array($config['app'] ?? null) ? $config['app'] : [];
    $locale = $app['default_locale'] ?? 'de-DE';
    if (!is_string($locale)) {
        throw new \RuntimeException('app.default_locale must be a string');
    }
    $translator = new Translator($locale, $projectRoot . '/translations');
    $errorTemplate = $projectRoot . '/templates/error.php';
    $pageTemplate = $projectRoot . '/templates/page.php';

    $sessionMiddleware = new SessionMiddleware($sessionConfig);

    $renderPage = static function (string $template, array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $template;
        return (string)ob_get_clean();
    };

    $router = new Router(new NotFoundHandler($translator, $errorTemplate));
    $router->add('GET', '/', static function (Request $request) use ($translator, $pageTemplate, $renderPage): Response {
        $body = $renderPage($pageTemplate, [
            'title' => $translator->trans('route.home.title'),
            'heading' => $translator->trans('route.home.heading'),
            'locale' => $translator->locale(),
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    });
    $router->add('POST', '/logout', static function (Request $request) use ($sessionMiddleware, $translator, $pageTemplate, $renderPage): Response {
        $sessionMiddleware->destroyCurrentSession();
        $body = $renderPage($pageTemplate, [
            'title' => $translator->trans('route.home.title'),
            'heading' => $translator->trans('route.logout.confirmation'),
            'locale' => $translator->locale(),
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    });

    if ($registerRoutes !== null) {
        $registerRoutes($router, $translator);
    }

    $workload = is_array($config['workload'] ?? null) ? $config['workload'] : [];
    $store = new WorkloadCounterStore(
        is_string($workload['storage_path'] ?? null) ? $workload['storage_path'] : $projectRoot . '/storage/workload',
        is_int($workload['window_seconds'] ?? null) ? $workload['window_seconds'] : 60,
        is_int($workload['client_limit'] ?? null) ? $workload['client_limit'] : 100,
        is_int($workload['global_limit'] ?? null) ? $workload['global_limit'] : 1000,
        is_int($workload['max_client_buckets'] ?? null) ? $workload['max_client_buckets'] : 1000
    );

    return new Kernel(
        $sessionMiddleware,
        new SecurityHeadersMiddleware($config),
        new RequestLimitMiddleware($config),
        new WorkloadLimitMiddleware($config, $store),
        $router,
        new CsrfMiddleware(),
        new ErrorController($translator, 500, $errorTemplate)
    );
}

/**
 * Application entry: build the request from globals (decoding JSON bodies),
 * run the pipeline, and return the response. JSON parse failures are
 * rejected early (413 depth / 422 malformed) and still pass through the
 * security-headers middleware so no response leaves without headers.
 *
 * @param array<string, mixed> $server
 * @param array<string, mixed> $query
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $configOverride merged over the file config (tests)
 * @param null|callable(Router, Translator): void $registerRoutes
 */
function run(array $server, array $query, array $post, string $rawBody, string $projectRoot, ?array $configOverride = null, ?callable $registerRoutes = null): Response
{
    $config = config($projectRoot);
    if ($configOverride !== null) {
        $config = array_replace_recursive($config, $configOverride);
    }

    $body = $post;
    $contentType = $server['CONTENT_TYPE'] ?? null;
    if ($rawBody !== '' && is_string($contentType) && str_contains(strtolower($contentType), 'application/json')) {
        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
            $body = is_array($decoded) ? $decoded : [];
        } catch (\JsonException $e) {
            $isDepth = str_contains(strtolower($e->getMessage()), 'depth');
            $rejection = ErrorResponse::withCode(
                $isDepth ? 413 : 422,
                $isDepth ? 'http.json_depth_exceeded' : 'http.invalid_json'
            );
            return (new SecurityHeadersMiddleware($config))->handle(
                Request::fromGlobals($server, $query, [], $rawBody),
                static fn(Request $r): Response => $rejection
            );
        }
    }

    $request = Request::fromGlobals($server, $query, $body, $rawBody);
    return createKernel($config, $projectRoot, $registerRoutes)->handle($request);
}

/**
 * Emit a response through the SAPI. CLI has no header support, so headers
 * are skipped there (tests inspect the Response object directly).
 */
function emit(Response $response): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($response->status());
        foreach ($response->headers() as $name => $value) {
            header($name . ': ' . $value);
        }
    }
    echo $response->body();
}
