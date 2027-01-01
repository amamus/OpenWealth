<?php
declare(strict_types=1);

namespace OpenWealth;

require_once __DIR__ . '/autoload.php';

use OpenWealth\Application\Controller\ErrorController;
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
 * Composition root (M2 Task 1). Order: config/autoload → bounded raw-body
 * read → session initialisation → security headers → request limits (owns
 * JSON decoding at the configured depth) → workload admission → router with
 * CSRF before-handler hook → controller. Composition failures are contained
 * by safeErrorResponse(); pipeline throwables by the kernel boundary, which
 * decorates every error response with the mandatory security headers.
 */

/**
 * Merge an override configuration over the base configuration.
 *
 * Associative sections merge recursively; LIST-valued keys (numeric arrays
 * such as workload.trusted_proxies) replace ATOMICALLY — an override list,
 * including an empty one, never leaves trailing base entries behind, which
 * array_replace_recursive() would do (review round 1, Important 7: clearing
 * trusted proxies must actually clear them).
 *
 * @param array<string, mixed> $base
 * @param array<string, mixed> $override
 * @return array<string, mixed>
 */
function mergeConfig(array $base, array $override): array
{
    foreach ($override as $key => $value) {
        if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
            if (array_is_list($value) || array_is_list($base[$key])) {
                $base[$key] = $value;
            } else {
                $base[$key] = mergeConfig($base[$key], $value);
            }
        } else {
            $base[$key] = $value;
        }
    }
    return $base;
}

/**
 * Read AT MOST $maxBytes + 1 bytes from a stream. The +1 byte lets the
 * request-limit stage detect oversize (strlen > max_body_bytes) while the
 * read itself stays bounded — no unbounded allocation ever happens
 * (review round 1, Critical 1).
 *
 * @param resource $stream
 */
function readBounded($stream, int $maxBytes): string
{
    $data = stream_get_contents($stream, $maxBytes + 1);
    return $data === false ? '' : $data;
}

/**
 * Read the raw request body with a hard bound BEFORE anything is allocated.
 * Wrong-typed or non-positive http.max_body_bytes fails closed instead of
 * being silently replaced with a default (review round 1, Important 4).
 *
 * @param array<string, mixed> $config full application config (uses 'http')
 */
function readRawBody(array $config): string
{
    $http = $config['http'] ?? [];
    if (!is_array($http)) {
        throw new \InvalidArgumentException('http config section must be an array');
    }
    $maxBytes = $http['max_body_bytes'] ?? 65536;
    if (!is_int($maxBytes) || $maxBytes <= 0) {
        throw new \InvalidArgumentException('http.max_body_bytes must be a positive integer');
    }
    $stream = @fopen('php://input', 'r');
    if ($stream === false) {
        return '';
    }
    try {
        return readBounded($stream, $maxBytes);
    } finally {
        fclose($stream);
    }
}

/**
 * Load the application configuration, merging the gitignored
 * config/local.php override when present (list-atomic merge).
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
            $config = mergeConfig($config, $override);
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
 * Application entry: build the request from globals, run the pipeline, and
 * return the response.
 *
 * Fix round 1 (Critical 1, Important 6): the raw body is read with a hard
 * bound (at most http.max_body_bytes + 1 bytes) BEFORE anything is
 * allocated, and JSON decoding happens inside the ordered request-limit
 * stage of the pipeline — so every rejection (size, depth, malformed JSON)
 * flows through session initialisation, security headers, workload admission
 * and routing instead of returning early. Any composition failure
 * (configuration, session initialisation, storage) is contained by the safe
 * outer boundary: a decorated, localized 500 that discloses no paths, class
 * names, SQL or stack traces.
 *
 * @param array<string, mixed> $server
 * @param array<string, mixed> $query
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $configOverride merged over the file config (tests)
 * @param null|callable(Router, Translator): void $registerRoutes
 */
function run(array $server, array $query, array $post, ?string $rawBody, string $projectRoot, ?array $configOverride = null, ?callable $registerRoutes = null): Response
{
    $config = null;
    try {
        $config = config($projectRoot);
        if ($configOverride !== null) {
            $config = mergeConfig($config, $configOverride);
        }
        if ($rawBody === null) {
            // Bounded read of php://input happens here, before allocation.
            $rawBody = readRawBody($config);
        }
        $request = Request::fromGlobals($server, $query, $post, $rawBody);
        return createKernel($config, $projectRoot, $registerRoutes)->handle($request);
    } catch (\Throwable) {
        return safeErrorResponse($projectRoot, $config, $server, $query, $post, $rawBody ?? '');
    }
}

/**
 * Safe outer error boundary for failures that happen before or outside the
 * kernel (configuration loading, session initialisation, storage setup).
 * Never discloses the underlying throwable: no paths, class names, SQL,
 * secrets or stack traces. Every branch decorates the response with the
 * mandatory security/no-store headers; the last-resort branch needs no
 * configuration, dictionary or template at all.
 *
 * @param array<string, mixed>|null $config
 * @param array<string, mixed> $server
 * @param array<string, mixed> $query
 * @param array<string, mixed> $post
 */
function safeErrorResponse(string $projectRoot, ?array $config, array $server, array $query, array $post, string $rawBody): Response
{
    $request = Request::fromGlobals($server, $query, $post, $rawBody);
    try {
        $config ??= config($projectRoot);
        $app = is_array($config['app'] ?? null) ? $config['app'] : [];
        $locale = $app['default_locale'] ?? 'de-DE';
        if (!is_string($locale)) {
            $locale = 'de-DE';
        }
        $translator = new Translator($locale, $projectRoot . '/translations');
        $response = (new ErrorController($translator, 500, $projectRoot . '/templates/error.php'))($request);
        return (new SecurityHeadersMiddleware($config))->decorate($response, $request);
    } catch (\Throwable) {
        try {
            // Last-resort localized boundary: fixed locale, minimal safe
            // configuration (no redirect, canonical host localhost).
            $translator = new Translator('de-DE', $projectRoot . '/translations');
            $response = (new ErrorController($translator, 500, $projectRoot . '/templates/error.php'))($request);
            $fallbackConfig = [
                'app' => ['canonical_host' => 'localhost'],
                'security' => ['force_https' => false],
            ];
            return (new SecurityHeadersMiddleware($fallbackConfig))->decorate($response, $request);
        } catch (\Throwable) {
            // Bare minimum: no template, dictionary or configuration — an
            // empty body that discloses nothing, still no-store and nosniff.
            return new Response(500, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ], '');
        }
    }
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
