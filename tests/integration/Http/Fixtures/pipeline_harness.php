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
 *   spy_route       register GET/POST /spy routes with a call counter
 *   spy_marker      test-only marker written by the spy after expiry
 *   spy_last_activity_older  ages last_activity in the setup controller only
 *   spy_echo_body   spy handler returns json_encode($request->body())
 *   boom_route      register GET /boom whose handler throws with a secret
 *                   message (pipeline-exception regression)
 *   unclassified_route  register GET+POST /unclassified WITHOUT route
 *                   metadata (fix round 3, Risk B omitted-metadata probe)
 *   project_root    override the project root passed to run() (the bootstrap
 *                   itself is always loaded from the real repo root): a
 *                   nonexistent root exercises the last-resort safe boundary
 *   fault           optional comma-separated portable operation faults; loaded
 *                   before the production autoloader, never a production flag
 *   probe_mutation  test-only $_SESSION mutation injected at the fault boundary
 *   expected_marker selects a boolean marker_preserved result, not marker output
 * Output: single JSON object on stdout, emitted after all session operations.
 *   session_start_calls and session_events are operation spies; no token or
 *   financial data is intentionally emitted.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
// Deterministic key resolution: the developer environment must never leak
// into tests (fix round 1, Important 3 — production fails closed without an
// explicit contract-format override; ADR-0012 format validation, not entropy).
putenv('OPENWEALTH_WORKLOAD_HASH_KEY');

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

if (isset($job['fault']) && is_string($job['fault']) && $job['fault'] !== '') {
    putenv('OW_SESSION_FAULT=' . $job['fault']);
}
if (isset($job['probe_mutation']) && is_string($job['probe_mutation']) && $job['probe_mutation'] !== '') {
    putenv('OW_SESSION_PROBE_MUTATION=' . $job['probe_mutation']);
}
// Always load the portable operation boundary so every pipeline run has a
// native session_start spy; selected faults still wrap the real operations.
require $repoRoot . '/tests/fixtures/session_operation_faults.php';

$out = [
    'threw' => null,
    'missing' => [],
    'status' => null,
    'headers' => [],
    'body' => '',
    'session_id' => '',
    'spy_calls' => 0,
    'session_active' => false,
    'session_ini_unchanged' => null,
    'session_start_calls' => 0,
    'marker_preserved' => null,
    'probe_mutation_present' => false,
    'session_events' => [],
];

$bootstrap = $repoRoot . '/src/bootstrap.php';
if (!is_file($bootstrap)) {
    $out['missing'][] = 'src/bootstrap.php';
    echo json_encode($out);
    exit(0);
}
require $bootstrap;

// Test-only work-descriptor extractors for the calc_route job flag (fix
// round 2, ADR-0011). Defined only when the metadata contract exists (the
// autoloader is registered by the bootstrap above) so this harness still
// runs against pre-metadata productions. Note: interface_exists, not
// class_exists — WorkDescriptorExtractor is an interface.
if (interface_exists(\OpenWealth\Http\WorkDescriptorExtractor::class)) {
    class HarnessBodyScenariosExtractor implements \OpenWealth\Http\WorkDescriptorExtractor
    {
        public function extract(\OpenWealth\Http\Request $request): ?array
        {
            $scenarios = $request->body()['scenarios'] ?? null;
            return is_array($scenarios) ? $scenarios : null;
        }
    }
    class HarnessAbsentExtractor implements \OpenWealth\Http\WorkDescriptorExtractor
    {
        public function extract(\OpenWealth\Http\Request $request): ?array
        {
            return null;
        }
    }
}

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
    // An explicit null exercises run()'s bounded php://input read (empty in
    // CLI). Absent raw_body derives matching bytes for ordinary form arrays;
    // explicit raw-empty/multipart cases remain available for framing tests.
    $rawBody = array_key_exists('raw_body', $job) ? $job['raw_body'] : '';
    if ($rawBody !== null && !is_string($rawBody)) {
        $rawBody = (string)$rawBody;
    }
    $contentType = isset($server['CONTENT_TYPE']) && is_string($server['CONTENT_TYPE'])
        ? strtolower($server['CONTENT_TYPE'])
        : '';
    $isForm = $contentType === '' || str_contains($contentType, 'application/x-www-form-urlencoded');
    if (!array_key_exists('raw_body', $job) && $post !== [] && $isForm) {
        $rawBody = http_build_query($post);
        $server['CONTENT_TYPE'] ??= 'application/x-www-form-urlencoded';
        $server['CONTENT_LENGTH'] ??= (string)strlen($rawBody);
    }
    $spyCalls = 0;

    $registerRoutes = null;
    if (!empty($job['spy_route']) || !empty($job['boom_route']) || !empty($job['calc_route']) || !empty($job['unclassified_route'])) {
        $registerRoutes = static function (OpenWealth\Http\Router $router, OpenWealth\Infrastructure\I18n\Translator $translator) use (&$spyCalls, $job): void {
            // Fix round 2 (ADR-0011): routes declare explicit matched-route
            // workload metadata. Pre-metadata productions ignore the extra
            // argument (null), so this harness runs against both.
            $nonCalc = class_exists(\OpenWealth\Http\RouteWorkload::class)
                ? \OpenWealth\Http\RouteWorkload::nonCalculation()
                : null;
            if (!empty($job['spy_route'])) {
                $handler = static function (OpenWealth\Http\Request $request) use (&$spyCalls, $job): OpenWealth\Http\Response {
                    $spyCalls++;
                    if (isset($job['spy_marker']) && is_string($job['spy_marker']) && $job['spy_marker'] !== '') {
                        $_SESSION['marker'] = $job['spy_marker'];
                    }
                    if (isset($job['spy_last_activity_older']) && is_int($job['spy_last_activity_older']) && $job['spy_last_activity_older'] > 0) {
                        $_SESSION['last_activity'] = time() - $job['spy_last_activity_older'];
                    }
                    $body = !empty($job['spy_echo_body']) ? (string)json_encode($request->body()) : 'spy-ok';
                    return new OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], $body);
                };
                $router->add('GET', '/spy', $handler, $nonCalc);
                $router->add('POST', '/spy', $handler, $nonCalc);
            }
            if (!empty($job['boom_route'])) {
                $router->add('GET', '/boom', static function (OpenWealth\Http\Request $request): OpenWealth\Http\Response {
                    throw new \RuntimeException('boom at /secret/internal/path with SQL password=hunter2');
                }, $nonCalc);
            }
            if (!empty($job['calc_route']) && class_exists(\OpenWealth\Http\RouteWorkload::class)) {
                // Test-only calculation routes with explicit metadata:
                // POST /calc extracts the body's 'scenarios' descriptor list;
                // GET /calcget declares calculation with an extractor that
                // always finds no descriptor (safe methods are NOT exempt).
                $calcHandler = static function (OpenWealth\Http\Request $request) use (&$spyCalls): OpenWealth\Http\Response {
                    $spyCalls++;
                    return new OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], 'calc-ok');
                };
                $router->add('POST', '/calc', $calcHandler, \OpenWealth\Http\RouteWorkload::calculation(new HarnessBodyScenariosExtractor()));
                $router->add('GET', '/calcget', $calcHandler, \OpenWealth\Http\RouteWorkload::calculation(new HarnessAbsentExtractor()));
            }
            if (!empty($job['unclassified_route'])) {
                // Fix round 3 (Risk B): routes registered WITHOUT metadata —
                // the production hook must reject them before the controller.
                $unclassifiedHandler = static function (OpenWealth\Http\Request $request) use (&$spyCalls): OpenWealth\Http\Response {
                    $spyCalls++;
                    return new OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], 'unclassified-ok');
                };
                $router->add('GET', '/unclassified', $unclassifiedHandler);
                $router->add('POST', '/unclassified', $unclassifiedHandler);
            }
        };
    }

    if (isset($job['session_id']) && is_string($job['session_id']) && $job['session_id'] !== '') {
        session_id($job['session_id']);
    }

    $sessionIniBefore = [
        'save_path' => ini_get('session.save_path'),
        'gc_probability' => ini_get('session.gc_probability'),
        'gc_divisor' => ini_get('session.gc_divisor'),
        'cookie_secure' => ini_get('session.cookie_secure'),
        'use_strict_mode' => ini_get('session.use_strict_mode'),
    ];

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
    } else {
        // 'project_root' overrides the project root passed to run() while the
        // bootstrap is loaded from the real repo root (fix round 2,
        // Important 5 — nonexistent-root last-resort boundary probe).
        $projectRoot = isset($job['project_root']) && is_string($job['project_root']) && $job['project_root'] !== ''
            ? $job['project_root']
            : $repoRoot;
        $response = OpenWealth\run($server, $query, $post, $rawBody, $projectRoot, $configOverride, $registerRoutes);
    }

    $out['status'] = $response->status();
    $out['headers'] = $response->headers();
    $out['body'] = preg_replace(
        '~(name="_csrf"\s+value=")[0-9a-f]{64}(")~i',
        '$1[REDACTED]$2',
        $response->body()
    ) ?? $response->body();
    $out['spy_calls'] = $spyCalls;
    $out['session_id'] = session_id();
    $out['session_active'] = session_status() === PHP_SESSION_ACTIVE;
    $out['session_ini_unchanged'] = $sessionIniBefore === [
        'save_path' => ini_get('session.save_path'),
        'gc_probability' => ini_get('session.gc_probability'),
        'gc_divisor' => ini_get('session.gc_divisor'),
        'cookie_secure' => ini_get('session.cookie_secure'),
        'use_strict_mode' => ini_get('session.use_strict_mode'),
    ];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
    $out['spy_calls'] = $spyCalls ?? 0;
}

$out['session_start_calls'] = \OpenWealth\Infrastructure\Session\ow_session_event_count('session_start');
$expectedMarker = $job['expected_marker'] ?? null;
if (is_string($expectedMarker) && $expectedMarker !== '') {
    $out['marker_preserved'] = ($_SESSION['marker'] ?? null) === $expectedMarker;
}
$out['probe_mutation_present'] = array_key_exists('probe_mutation', $_SESSION ?? []);
$out['session_events'] = \OpenWealth\Infrastructure\Session\ow_session_events();
$json = (string)json_encode($out);
if (preg_match('~name="_csrf"\s+value="[0-9a-f]{64}"~i', $json) === 1) {
    fwrite(STDERR, "unredacted form token disclosure blocked\n");
    exit(3);
}
echo $json;
