<?php
declare(strict_types=1);

/**
 * Subprocess harness for SessionBoundaryTest.
 *
 * Native PHP session state cannot be reset safely inside the test runner
 * process (session_start() is once-per-process and CLI treats any prior
 * output as "headers already sent"), so the integration test drives the
 * REAL native file save handler through isolated PHP subprocesses, as the
 * M2 Task 1 addendum explicitly permits. This script is test
 * infrastructure: it is not a *Test.php file and is never discovered by
 * the test runner.
 *
 * Usage: php session_harness.php <job-file.json> <repo-root>
 *
 * Job JSON keys:
 *   project_root  temp project root containing public/ and storage/
 *   config        full application config array (with a 'session' section)
 *   session_id    cookie-jar session id to adopt before start, or null
 *   action        'apply_only' | 'handle' | 'destroy'
 *   poke          assoc array written into $_SESSION before handle()
 *   marker        string written into $_SESSION['marker'] after handle()
 *   request       ['method' =>, 'uri' =>, 'remote_addr' =>]
 *
 * Output: single JSON object on stdout. No output may be produced before
 * the session operations (CLI would refuse session_start() afterwards),
 * so all reporting is collected and emitted at the very end.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

require $repoRoot . '/src/autoload.php';

$out = [
    'threw' => null,
    'threw_at' => null,
    'session_status' => session_status(),
    'session_id' => '',
    'session_data' => [],
    'module' => session_module_name(),
    'save_path' => ini_get('session.save_path'),
    'cookie_params' => session_get_cookie_params(),
    'ini' => [
        'use_strict_mode' => ini_get('session.use_strict_mode'),
        'use_only_cookies' => ini_get('session.use_only_cookies'),
        'use_trans_sid' => ini_get('session.use_trans_sid'),
        'use_cookies' => ini_get('session.use_cookies'),
        'cookie_lifetime' => ini_get('session.cookie_lifetime'),
    ],
    'request_seen' => null,
    'response' => null,
];

$required = [
    'OpenWealth\\Infrastructure\\Session\\SessionConfig',
    'OpenWealth\\Http\\Middleware\\SessionMiddleware',
    'OpenWealth\\Http\\Request',
    'OpenWealth\\Http\\Response',
];
$missing = [];
foreach ($required as $class) {
    if (!class_exists($class)) {
        $missing[] = $class;
    }
}
if ($missing !== []) {
    $out['threw'] = ['class' => 'MissingClass', 'message' => 'Missing: ' . implode(', ', $missing)];
    $out['threw_at'] = 'bootstrap';
    echo json_encode($out);
    exit(0);
}

$projectRoot = (string)$job['project_root'];
$action = (string)($job['action'] ?? 'handle');

try {
    if (isset($job['session_id']) && is_string($job['session_id']) && $job['session_id'] !== '') {
        // Simulate the browser returning its session cookie (CLI cannot send
        // real Cookie headers); strict mode validates the id at session_start.
        session_id($job['session_id']);
    }

    try {
        $config = OpenWealth\Infrastructure\Session\SessionConfig::fromArray(
            $job['config'],
            $projectRoot,
            $projectRoot . '/public'
        );
    } catch (\Throwable $e) {
        $out['threw_at'] = 'fromArray';
        throw $e;
    }

    try {
        $config->apply();
    } catch (\Throwable $e) {
        $out['threw_at'] = 'apply';
        throw $e;
    }

    if ($action !== 'apply_only') {
        $middleware = new OpenWealth\Http\Middleware\SessionMiddleware($config);
        try {
            if ($action === 'destroy') {
                $middleware->destroyCurrentSession();
            } else {
                if (isset($job['poke']) && is_array($job['poke'])) {
                    foreach ($job['poke'] as $key => $value) {
                        $_SESSION[$key] = $value;
                    }
                }
                $requestData = is_array($job['request'] ?? null) ? $job['request'] : [];
                $request = OpenWealth\Http\Request::fromGlobals(
                    [
                        'REQUEST_METHOD' => (string)($requestData['method'] ?? 'GET'),
                        'REQUEST_URI' => (string)($requestData['uri'] ?? '/'),
                        'REMOTE_ADDR' => (string)($requestData['remote_addr'] ?? '127.0.0.1'),
                    ],
                    [],
                    [],
                    ''
                );
                $seen = null;
                $response = $middleware->handle(
                    $request,
                    static function (OpenWealth\Http\Request $req) use (&$seen): OpenWealth\Http\Response {
                        $seen = ['method' => $req->method(), 'path' => $req->path()];
                        return new OpenWealth\Http\Response(200, ['X-Test' => 'yes'], 'ok');
                    }
                );
                $out['request_seen'] = $seen;
                $out['response'] = ['status' => $response->status(), 'body' => $response->body()];
                if (isset($job['marker']) && is_string($job['marker']) && session_status() === PHP_SESSION_ACTIVE) {
                    // Simulate controller work during the request.
                    $_SESSION['marker'] = $job['marker'];
                }
            }
        } catch (\Throwable $e) {
            $out['threw_at'] = 'handle';
            throw $e;
        }
    }

    $out['session_status'] = session_status();
    $out['session_id'] = session_id();
    $out['session_data'] = $_SESSION ?? [];
    $out['module'] = session_module_name();
    $out['save_path'] = ini_get('session.save_path');
    $out['cookie_params'] = session_get_cookie_params();
    $out['ini'] = [
        'use_strict_mode' => ini_get('session.use_strict_mode'),
        'use_only_cookies' => ini_get('session.use_only_cookies'),
        'use_trans_sid' => ini_get('session.use_trans_sid'),
        'use_cookies' => ini_get('session.use_cookies'),
        'cookie_lifetime' => ini_get('session.cookie_lifetime'),
    ];

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
    $out['session_status'] = session_status();
    $out['session_id'] = session_id();
}

echo json_encode($out);
