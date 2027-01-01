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
 *   action        'apply_only' | 'handle' | 'destroy' | 'cleanup'
 *                 'cleanup' (fix round 3, Important 3) runs ONE bounded
 *                 pre-session SessionCleanup pass with explicit
 *                 COMPLETE/SATURATED semantics and NO session_start();
 *                 max_work and deletion_cap select the operation budget C
 *                 and the deletion cap (defaults: the configured values)
 *   max_work      int operation budget C for the 'cleanup' action
 *   deletion_cap  int deletion cap for the 'cleanup' action
 *   poke          assoc array written into $_SESSION before handle(); a value
 *                 of {"$now_minus": N} resolves to time()-N inside the child
 *   marker        string written into $_SESSION['marker'] after handle()
 *   request       ['method' =>, 'uri' =>, 'remote_addr' =>]
 *   hostile_gc    set gc_probability=1/gc_divisor=1 before apply() (inherited
 *                 hostile php.ini simulation)
 *   dummy_handler register a non-files save handler before apply()
 *   dir_mode      int mode applied to the storage directory around the
 *                 action (restored to 0700 in a finally block): adverse
 *                 filesystem simulation, e.g. 0500 makes cleanup unlink()
 *                 fail while reads/locks still work; for the 'cleanup'
 *                 action it is applied BEFORE the pass (0300 makes
 *                 iterator construction fail)
 *   output_before_handle  echo to stdout AFTER apply() but BEFORE the
 *                 middleware runs (fix round 3, Minor 4): makes
 *                 session_regenerate_id() fail with "headers already sent".
 *                 Pollutes stdout, so combine with result_file.
 *   result_file   when set, the JSON result is written to this file instead
 *                 of stdout (for jobs that deliberately pollute stdout)
 *   fault         optional portable operation-boundary fault selected from
 *                 tests/fixtures/session_operation_faults.php (for example
 *                 filemtime, cleanup_open, cleanup_unlink, cleanup_unlock,
 *                 cleanup_close); no production test flag is involved
 *
 * Output: single JSON object on stdout. No output may be produced before
 * the session operations (CLI would refuse session_start() afterwards),
 * so all reporting is collected and emitted at the very end.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

/**
 * Non-files save handler used to prove SessionConfig fails closed before
 * session_start() when the native files handler is not configured.
 */
class FixRound1DummySessionHandler implements \SessionHandlerInterface
{
    public static int $writes = 0;

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false { return ''; }
    public function write(string $id, string $data): bool { self::$writes++; return true; }
    public function destroy(string $id): bool { return true; }
    public function gc(int $max_lifetime): int|false { return 0; }
    public function create_sid(): string { return bin2hex(random_bytes(16)); }
    public function validateId(string $id): bool { return true; }
}

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

if (isset($job['fault']) && is_string($job['fault']) && $job['fault'] !== '') {
    putenv('OW_SESSION_FAULT=' . $job['fault']);
    require $repoRoot . '/tests/fixtures/session_operation_faults.php';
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
    'gc_probability' => null,
    'dummy_writes' => 0,
    'cleanup' => null,
];

$required = [
    'OpenWealth\\Infrastructure\\Session\\SessionConfig',
    'OpenWealth\\Infrastructure\\Session\\SessionCleanup',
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

    if (!empty($job['hostile_gc'])) {
        // Simulate an inherited hostile php.ini: native GC would run on every
        // session_start() unless the application disables it.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '1');
    }
    if (!empty($job['dummy_handler'])) {
        // Simulate a host that registered a non-files save handler.
        session_set_save_handler(new FixRound1DummySessionHandler(), true);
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

    $cleanupAction = ($action === 'cleanup');
    if ($cleanupAction) {
        // Fix round 3 (Important 3): one bounded pre-session cleanup pass
        // with explicit COMPLETE/SATURATED semantics. NO session_start()
        // happens in this action; the pass runs directly against the
        // approved store. dir_mode is applied BEFORE the pass to simulate
        // adverse filesystem conditions.
        $cleanup = new OpenWealth\Infrastructure\Session\SessionCleanup($config);
        $maxWork = $job['max_work'] ?? $config->operationBudget();
        $deletionCap = $job['deletion_cap'] ?? $config->cleanupBatch();
        $dirMode = $job['dir_mode'] ?? null;
        if (is_int($dirMode)) {
            @chmod($config->storagePath(), $dirMode);
            clearstatcache();
        }
        try {
            $out['cleanup'] = $cleanup->run((int)$maxWork, (int)$deletionCap);
        } catch (\Throwable $e) {
            $out['threw_at'] = 'cleanup';
            throw $e;
        } finally {
            if (is_int($dirMode)) {
                @chmod($config->storagePath(), 0700);
                clearstatcache();
            }
        }
    }

    if (!$cleanupAction) {
        try {
            $config->apply();
        } catch (\Throwable $e) {
            $out['threw_at'] = 'apply';
            throw $e;
        }
    }

    if (!$cleanupAction && !empty($job['output_before_handle'])) {
        // Fix round 3 (Minor 4): emit output AFTER apply() but BEFORE the
        // middleware runs, so session_regenerate_id() fails ("headers already
        // sent") — the adverse trigger for the unchecked-regeneration path.
        echo "output before handle\n";
    }

    if (!$cleanupAction && $action !== 'apply_only') {
        $middleware = new OpenWealth\Http\Middleware\SessionMiddleware($config);
        // Adverse filesystem simulation (fix round 2): lock the store AFTER
        // apply() created the session file; restored in finally before the
        // session is written back.
        $dirMode = $job['dir_mode'] ?? null;
        if (is_int($dirMode)) {
            @chmod($config->storagePath(), $dirMode);
            clearstatcache();
        }
        try {
            if ($action === 'destroy') {
                $middleware->destroyCurrentSession();
            } else {
                if (isset($job['poke']) && is_array($job['poke'])) {
                    foreach ($job['poke'] as $key => $value) {
                        if (is_array($value) && isset($value['$now_minus'])) {
                            // Resolved against the CHILD clock so boundary
                            // assertions are deterministic.
                            $value = time() - (int)$value['$now_minus'];
                        }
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
        } finally {
            if (is_int($dirMode)) {
                @chmod($config->storagePath(), 0700);
                clearstatcache();
            }
        }
    }

    $out['session_status'] = session_status();
    $out['session_id'] = session_id();
    $out['session_data'] = $_SESSION ?? [];
    $out['module'] = session_module_name();
    $out['save_path'] = ini_get('session.save_path');
    $out['gc_probability'] = ini_get('session.gc_probability');
    $out['dummy_writes'] = FixRound1DummySessionHandler::$writes;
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

// When the job requested early output (output_before_handle), stdout is
// deliberately polluted, so the result goes to a result FILE instead
// (same pattern as session_ini_probe.php).
if (isset($job['result_file']) && is_string($job['result_file']) && $job['result_file'] !== '') {
    file_put_contents($job['result_file'], (string)json_encode($out));
} else {
    echo json_encode($out);
}
