<?php
declare(strict_types=1);

/**
 * Subprocess harness for CsrfMiddlewareTest.
 *
 * CsrfMiddleware requires an ACTIVE native session (fail closed), and the
 * CLI test runner cannot start sessions in-process (any prior output counts
 * as "headers already sent"), so CSRF behaviour is verified through isolated
 * PHP subprocesses against the real session storage. Test infrastructure:
 * not a *Test.php file, never discovered by the runner.
 *
 * Usage: php csrf_harness.php <job-file.json> <repo-root>
 *
 * Job JSON keys: config_override, session_id, action
 *   ('token' | 'validate' | 'validate_no_session'), method, header_token,
 *   body_token, token_calls.
 * Output: single JSON object on stdout (produced only after all session
 * operations, because CLI refuses session calls after output).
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

$out = ['threw' => null, 'missing' => [], 'token' => null, 'tokens' => [], 'session_token' => null, 'result' => null, 'message' => null, 'session_id' => ''];

$bootstrap = $repoRoot . '/src/bootstrap.php';
if (!is_file($bootstrap)) {
    $out['missing'][] = 'src/bootstrap.php';
    echo json_encode($out);
    exit(0);
}
require $bootstrap;

foreach (['OpenWealth\\Http\\Middleware\\CsrfMiddleware', 'OpenWealth\\Infrastructure\\Session\\SessionConfig', 'OpenWealth\\Http\\Request', 'OpenWealth\\Http\\Response', 'OpenWealth\\Http\\ErrorResponse'] as $class) {
    if (!class_exists($class)) {
        $out['missing'][] = $class;
    }
}
if ($out['missing'] !== []) {
    echo json_encode($out);
    exit(0);
}

try {
    $config = array_replace_recursive(OpenWealth\config($repoRoot), is_array($job['config_override'] ?? null) ? $job['config_override'] : []);
    $action = (string)($job['action'] ?? 'validate');

    if ($action !== 'validate_no_session') {
        if (isset($job['session_id']) && is_string($job['session_id']) && $job['session_id'] !== '') {
            session_id($job['session_id']);
        }
        $sessionConfig = OpenWealth\Infrastructure\Session\SessionConfig::fromArray($config, $repoRoot, $repoRoot . '/public');
        $sessionConfig->apply();
    }

    $csrf = null;
    if (isset($job['locale']) && is_string($job['locale']) && $job['locale'] !== '') {
        // Fix round 1 (Important 8): wire the external-dictionary translator
        // so rejections carry localized messages. Pre-fix the constructor
        // ignores the extra argument (code-only responses).
        $translator = new OpenWealth\Infrastructure\I18n\Translator((string)$job['locale'], $repoRoot . '/translations');
        $csrf = new OpenWealth\Http\Middleware\CsrfMiddleware($translator);
    } else {
        $csrf = new OpenWealth\Http\Middleware\CsrfMiddleware();
    }

    if ($action === 'token') {
        $calls = max(1, (int)($job['token_calls'] ?? 1));
        for ($i = 0; $i < $calls; $i++) {
            $out['tokens'][] = $csrf->token();
        }
        $out['token'] = $out['tokens'][0];
    } else {
        $server = ['REQUEST_METHOD' => (string)($job['method'] ?? 'POST'), 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '203.0.113.7'];
        if (isset($job['header_token']) && is_string($job['header_token'])) {
            $server['HTTP_X_CSRF_TOKEN'] = $job['header_token'];
        }
        $body = [];
        if (isset($job['body_token']) && is_string($job['body_token'])) {
            $body['_csrf'] = $job['body_token'];
        }
        $request = OpenWealth\Http\Request::fromGlobals($server, [], $body, '');
        $result = $csrf->validate($request);
        if ($result instanceof OpenWealth\Http\Response) {
            $decoded = json_decode($result->body(), true);
            $out['result'] = ['status' => $result->status(), 'code' => is_array($decoded) ? ($decoded['error']['code'] ?? null) : null];
            $out['message'] = is_array($decoded) ? ($decoded['error']['message'] ?? null) : null;
        }
    }

    $out['session_id'] = session_id();
    $out['session_token'] = $_SESSION['csrf_token'] ?? null;
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
}

echo json_encode($out);
