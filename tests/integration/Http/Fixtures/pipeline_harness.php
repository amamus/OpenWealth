<?php
declare(strict_types=1);

/**
 * Subprocess harness for FrontControllerPipelineTest.
 *
 * Drives the REAL composition root (src/bootstrap.php: config, session
 * initialisation, middleware pipeline, router, CSRF hook, error boundary)
 * through isolated PHP subprocesses, because native session state cannot be
 * reset in the runner process. Test infrastructure: not a *Test.php file.
 *
 * Usage: php pipeline_harness.php <job-file.json> <repo-root>
 *
 * Job JSON keys:
 *   mode            'run' (full front controller via OpenWealth\run) or
 *                   'kernel' (OpenWealth\createKernel + manual Request)
 *   config_override merged over config/app.php (temp storage paths, locale)
 *   server          $_SERVER-style array (REQUEST_METHOD, REQUEST_URI,
 *                   REMOTE_ADDR, HTTPS, CONTENT_TYPE, HTTP_X_CSRF_TOKEN, ...)
 *   query, post, raw_body  raw_body may be null/absent → run() reads the
 *                   bounded php://input itself (empty in CLI)
 *   session_id      cookie-jar id adopted before the session starts
 *   get_csrf_token  also call $kernel->csrfToken() (kernel mode)
 *   spy_route       register GET/POST /spy routes with a call counter
 *   spy_echo_body   spy handler returns json_encode($request->body())
 *   boom_route      register GET /boom whose handler throws with a secret
 *                   message (pipeline-exception regression)
 * Output: single JSON object on stdout, emitted after all session operations.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
// Deterministic key resolution: the developer environment must never leak
// into tests (fix round 1, Important 3 — production fails closed without an
// explicit high-entropy override).
putenv('OPENWEALTH_WORKLOAD_HASH_KEY');

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

$out = [
    'threw' => null,
    'missing' => [],
    'status' => null,
    'headers' => [],
    'body' => '',
    'session_id' => '',
    'csrf_token' => null,
    'spy_calls' => 0,
    'session_active' => false,
];

$bootstrap = $repoRoot . '/src/bootstrap.php';
if (!is_file($bootstrap)) {
    $out['missing'][] = 'src/bootstrap.php';
    echo json_encode($out);
    exit(0);
}
require $bootstrap;

foreach ([
    'OpenWealth\\Http\\Kernel',
    'OpenWealth\\Http\\Router',
    'OpenWealth\\Http\\NotFoundHandler',
    'OpenWealth\\Http\\Middleware\\CsrfMiddleware',
    'OpenWealth\\Http\\Middleware\\SecurityHeadersMiddleware',
    'OpenWealth\\Application\\Controller\\ErrorController',
    'OpenWealth\\Infrastructure\\I18n\\Translator',
] as $class) {
    if (!class_exists($class)) {
        $out['missing'][] = $class;
    }
}
foreach (['OpenWealth\\config', 'OpenWealth\\createKernel', 'OpenWealth\\run', 'OpenWealth\\emit'] as $function) {
    if (!function_exists($function)) {
        $out['missing'][] = $function;
    }
}
if ($out['missing'] !== []) {
    echo json_encode($out);
    exit(0);
}

try {
    $configOverride = is_array($job['config_override'] ?? null) ? $job['config_override'] : [];
    $server = is_array($job['server'] ?? null) ? $job['server'] : ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'];
    $query = is_array($job['query'] ?? null) ? $job['query'] : [];
    $post = is_array($job['post'] ?? null) ? $job['post'] : [];
    // Absent raw_body keeps the historical '' (form) behaviour; an explicit
    // null exercises run()'s own bounded php://input read (empty in CLI).
    $rawBody = array_key_exists('raw_body', $job) ? $job['raw_body'] : '';
    if ($rawBody !== null && !is_string($rawBody)) {
        $rawBody = (string)$rawBody;
    }
    $spyCalls = 0;

    $registerRoutes = null;
    if (!empty($job['spy_route']) || !empty($job['boom_route'])) {
        $registerRoutes = static function (OpenWealth\Http\Router $router, OpenWealth\Infrastructure\I18n\Translator $translator) use (&$spyCalls, $job): void {
            if (!empty($job['spy_route'])) {
                $handler = static function (OpenWealth\Http\Request $request) use (&$spyCalls, $job): OpenWealth\Http\Response {
                    $spyCalls++;
                    $body = !empty($job['spy_echo_body']) ? (string)json_encode($request->body()) : 'spy-ok';
                    return new OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], $body);
                };
                $router->add('GET', '/spy', $handler);
                $router->add('POST', '/spy', $handler);
            }
            if (!empty($job['boom_route'])) {
                $router->add('GET', '/boom', static function (OpenWealth\Http\Request $request): OpenWealth\Http\Response {
                    throw new \RuntimeException('boom at /secret/internal/path with SQL password=hunter2');
                });
            }
        };
    }

    if (isset($job['session_id']) && is_string($job['session_id']) && $job['session_id'] !== '') {
        session_id($job['session_id']);
    }

    if (($job['mode'] ?? 'run') === 'kernel') {
        $base = OpenWealth\config($repoRoot);
        // Same list-atomic merge semantics as run() once available (fix round
        // 1, Important 7); falls back to the legacy merge before that exists.
        $config = function_exists('OpenWealth\\mergeConfig')
            ? OpenWealth\mergeConfig($base, $configOverride)
            : array_replace_recursive($base, $configOverride);
        $kernel = OpenWealth\createKernel($config, $repoRoot, $registerRoutes);
        $request = OpenWealth\Http\Request::fromGlobals($server, $query, $post, $rawBody ?? '');
        $response = $kernel->handle($request);
        if (!empty($job['get_csrf_token'])) {
            $out['csrf_token'] = $kernel->csrfToken();
        }
    } else {
        $response = OpenWealth\run($server, $query, $post, $rawBody, $repoRoot, $configOverride, $registerRoutes);
    }

    $out['status'] = $response->status();
    $out['headers'] = $response->headers();
    $out['body'] = $response->body();
    $out['spy_calls'] = $spyCalls;
    $out['session_id'] = session_id();
    $out['session_active'] = session_status() === PHP_SESSION_ACTIVE;
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
    $out['spy_calls'] = $spyCalls ?? 0;
}

echo json_encode($out);
