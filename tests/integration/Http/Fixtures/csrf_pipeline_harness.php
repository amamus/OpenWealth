<?php
declare(strict_types=1);

/**
 * Full-pipeline CSRF workflow harness (M2 Task 1 fix round 4, Risk B).
 *
 * Every form issuance and subsequent validation runs through
 * createKernel()->handle(), hence through counter admission and the admitted
 * session boundary. No SessionConfig::apply() or session_start() is called by
 * this harness. Issued tokens and session IDs remain local variables; output
 * contains only statuses, booleans, counts and file-existence maps. A final
 * disclosure guard exits nonzero instead of emitting any issued token.
 *
 * Job: config_override (must select temporary session/workload stores),
 * calc_route, plain_route, workflow[list]. Step keys: method, path, server,
 * post, session_id (null, literal, or @jarRef), jar_ref, token_ref, use_token,
 * token_target (header|body), accessor (before|after|both), skip_handle,
 * direct_validate_no_session.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
putenv('OPENWEALTH_WORKLOAD_HASH_KEY');

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

$out = ['threw' => null, 'missing' => [], 'workflow' => []];
require $repoRoot . '/tests/fixtures/session_operation_faults.php';
require $repoRoot . '/src/bootstrap.php';

final class CsrfPipelineScenariosExtractor implements \OpenWealth\Http\WorkDescriptorExtractor
{
    public function extract(\OpenWealth\Http\Request $request): ?array
    {
        $scenarios = $request->body()['scenarios'] ?? null;
        return is_array($scenarios) ? $scenarios : null;
    }
}

$configOverride = is_array($job['config_override'] ?? null) ? $job['config_override'] : [];
$config = OpenWealth\mergeConfig(OpenWealth\config($repoRoot), $configOverride);
$storagePath = $config['session']['storage_path'] ?? null;
$workloadStorage = $config['workload']['storage_path'] ?? null;
if (!is_string($storagePath) || $storagePath === '' || !is_string($workloadStorage) || $workloadStorage === '') {
    fwrite(STDERR, "temporary stores are required\n");
    exit(2);
}

$sessionFileCount = static function () use ($storagePath): int {
    return count(glob(rtrim($storagePath, '/\\') . '/sess_*') ?: []);
};
$issuedTokens = [];
$jars = [];
$createdAtBySession = [];
$csrfEvidence = [];
$spyCalls = 0;
$activeTokenRef = 'default';

$registerRoutes = static function (
    \OpenWealth\Http\Router $router,
    \OpenWealth\Infrastructure\I18n\Translator $translator,
    $tokenProvider = null,
) use (&$issuedTokens, &$csrfEvidence, &$spyCalls, &$activeTokenRef, $job): void {
    $nonCalc = \OpenWealth\Http\RouteWorkload::nonCalculation();
    $router->add('GET', '/csrf-form', static function (\OpenWealth\Http\Request $request) use ($tokenProvider, &$issuedTokens, &$csrfEvidence, &$activeTokenRef): \OpenWealth\Http\Response {
        if (!is_object($tokenProvider) || !method_exists($tokenProvider, 'token')) {
            throw new \RuntimeException('request-scoped CSRF token provider is not injected');
        }
        $ref = $activeTokenRef;
        $first = $tokenProvider->token();
        $second = $tokenProvider->token();
        if (!is_string($first) || !is_string($second)) {
            throw new \RuntimeException('CSRF token provider returned a non-string');
        }
        $issuedTokens[$ref] = $first;
        $sessionToken = $_SESSION['csrf_token'] ?? null;
        $body = 'form-ready';
        $csrfEvidence[$ref] = [
            'format' => preg_match('/^[0-9a-f]{64}$/', $first) === 1,
            'stable' => hash_equals($first, $second),
            'bound' => is_string($sessionToken) && hash_equals($first, $sessionToken),
            'active' => session_status() === PHP_SESSION_ACTIVE,
            'not_in_body' => !str_contains($body, $first),
        ];
        return new \OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], $body);
    }, $nonCalc);

    $submit = static function (\OpenWealth\Http\Request $request) use (&$spyCalls): \OpenWealth\Http\Response {
        $spyCalls++;
        return new \OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], 'csrf-ok');
    };
    foreach (['GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        $router->add($method, '/csrf-submit', $submit, $nonCalc);
    }

    if (!empty($job['plain_route'])) {
        $router->add('GET', '/csrf-plain', static function (\OpenWealth\Http\Request $request) use ($tokenProvider, &$csrfEvidence): \OpenWealth\Http\Response {
            $csrf = new \OpenWealth\Http\Middleware\CsrfMiddleware(null, $tokenProvider);
            $post = \OpenWealth\Http\Request::fromGlobals(
                ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/csrf-submit', 'REMOTE_ADDR' => '127.0.0.1'],
                [],
                [],
                ''
            );
            $result = $csrf->validate($post);
            $decoded = $result instanceof \OpenWealth\Http\Response ? json_decode($result->body(), true) : null;
            $csrfEvidence['plain'] = [
                'status' => $result instanceof \OpenWealth\Http\Response ? $result->status() : null,
                'code' => is_array($decoded) ? ($decoded['error']['code'] ?? null) : null,
                'message' => is_array($decoded) ? ($decoded['error']['message'] ?? null) : null,
            ];
            return new \OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], 'plain-ok');
        }, $nonCalc);
    }

    if (!empty($job['calc_route'])) {
        $router->add('POST', '/calc', static function (\OpenWealth\Http\Request $request) use (&$spyCalls): \OpenWealth\Http\Response {
            $spyCalls++;
            return new \OpenWealth\Http\Response(200, ['Content-Type' => 'text/plain'], 'calc-ok');
        }, \OpenWealth\Http\RouteWorkload::calculation(new CsrfPipelineScenariosExtractor()));
    }
};

try {
    $kernel = OpenWealth\createKernel($config, $repoRoot, $registerRoutes);
    $accessor = static function () use ($kernel): array {
        try {
            $value = $kernel->csrfToken();
            unset($value);
            return ['returned' => true, 'class' => null, 'message' => null];
        } catch (\Throwable $e) {
            return ['returned' => false, 'class' => get_class($e), 'message' => $e->getMessage()];
        }
    };

    $steps = is_array($job['workflow'] ?? null) ? $job['workflow'] : [];
    foreach ($steps as $step) {
        if (!is_array($step)) {
            throw new \RuntimeException('invalid workflow step');
        }
        $fault = $step['fault'] ?? '';
        if (!is_string($fault)) {
            throw new \RuntimeException('invalid workflow fault');
        }
        putenv($fault === '' ? 'OW_SESSION_FAULT' : 'OW_SESSION_FAULT=' . $fault);
        $activeTokenRef = (string)($step['token_ref'] ?? 'default');
        $method = (string)($step['method'] ?? 'GET');
        $path = (string)($step['path'] ?? '/csrf-form');
        $server = is_array($step['server'] ?? null) ? $step['server'] : [];
        $server['REQUEST_METHOD'] = $method;
        $server['REQUEST_URI'] = $path;
        $server['REMOTE_ADDR'] ??= '127.0.0.1';
        $server['HTTPS'] ??= 'on';
        $post = is_array($step['post'] ?? null) ? $step['post'] : [];

        $inputRef = $step['session_id'] ?? null;
        $resolvedInput = null;
        if (is_string($inputRef) && str_starts_with($inputRef, '@')) {
            $ref = substr($inputRef, 1);
            $resolvedInput = $jars[$ref] ?? null;
            if (!is_string($resolvedInput) || $resolvedInput === '') {
                throw new \RuntimeException('session jar reference is unavailable');
            }
        } elseif (is_string($inputRef) && $inputRef !== '') {
            $resolvedInput = $inputRef;
        }
        session_id($resolvedInput ?? '');

        if (isset($step['use_token'])) {
            $ref = (string)$step['use_token'];
            $token = $issuedTokens[$ref] ?? null;
            if (!is_string($token) || $token === '') {
                throw new \RuntimeException('issued token reference is unavailable');
            }
            if (($step['token_target'] ?? 'header') === 'body') {
                $post['_csrf'] = $token;
            } else {
                $server['HTTP_X_CSRF_TOKEN'] = $token;
            }
        }

        $contentType = isset($server['CONTENT_TYPE']) && is_string($server['CONTENT_TYPE'])
            ? strtolower($server['CONTENT_TYPE'])
            : '';
        $isForm = $contentType === '' || str_contains($contentType, 'application/x-www-form-urlencoded');
        $rawBody = '';
        if (array_key_exists('raw_body', $step)) {
            if (!is_string($step['raw_body'])) {
                throw new \RuntimeException('invalid workflow raw body');
            }
            $rawBody = $step['raw_body'];
        } elseif ($post !== [] && $isForm) {
            // Ordinary form simulations carry the same bytes and declaration
            // as a real urlencoded request. Explicit raw-empty/multipart cases
            // remain available for fail-closed framing regressions.
            $rawBody = http_build_query($post);
            $server['CONTENT_TYPE'] ??= 'application/x-www-form-urlencoded';
            $server['CONTENT_LENGTH'] ??= (string)strlen($rawBody);
        }

        $filesBefore = $sessionFileCount();
        $accessorMode = (string)($step['accessor'] ?? 'none');
        $before = null;
        $after = null;
        if ($accessorMode === 'before' || $accessorMode === 'both') {
            $before = $accessor();
        }

        $direct = null;
        if (!empty($step['direct_validate_no_session'])) {
            try {
                $csrf = new \OpenWealth\Http\Middleware\CsrfMiddleware();
                $request = \OpenWealth\Http\Request::fromGlobals($server, [], $post, $rawBody);
                $csrf->validate($request);
                $direct = ['returned' => true, 'class' => null];
            } catch (\Throwable $e) {
                $direct = ['returned' => false, 'class' => get_class($e)];
            }
        }

        $response = null;
        if (empty($step['skip_handle'])) {
            $request = \OpenWealth\Http\Request::fromGlobals($server, [], $post, $rawBody);
            $response = $kernel->handle($request);
        }

        if ($accessorMode === 'after' || $accessorMode === 'both') {
            $sessionTokenBefore = $_SESSION['csrf_token'] ?? null;
            $after = $accessor();
            $after['session_token_unchanged'] = $sessionTokenBefore === ($_SESSION['csrf_token'] ?? null);
        }

        if (isset($issuedTokens[$activeTokenRef])) {
            foreach ($issuedTokens as $otherRef => $otherToken) {
                if ($otherRef !== $activeTokenRef) {
                    $csrfEvidence[$activeTokenRef]['distinct_from_' . $otherRef] = !hash_equals($issuedTokens[$activeTokenRef], $otherToken);
                }
            }
        }

        if (isset($step['jar_ref']) && session_id() !== '') {
            $jars[(string)$step['jar_ref']] = session_id();
        }
        $sessionActive = session_status() === PHP_SESSION_ACTIVE;
        if ($sessionActive && array_key_exists('session_marker', $step)) {
            if (!is_string($step['session_marker'])) {
                throw new \RuntimeException('invalid workflow session marker');
            }
            $_SESSION['marker'] = $step['session_marker'];
        }
        if ($sessionActive && array_key_exists('session_locale', $step)) {
            // Test-only persisted-state seeding, including malformed values.
            // This happens after the response and before the native write close.
            $_SESSION['locale'] = $step['session_locale'];
        }
        $localeValue = $sessionActive && array_key_exists('locale', $_SESSION) ? $_SESSION['locale'] : null;
        $locale = is_string($localeValue) ? $localeValue : null;
        $localeType = $sessionActive && array_key_exists('locale', $_SESSION) ? gettype($localeValue) : 'unset';
        $activeIssuedToken = $issuedTokens[$activeTokenRef] ?? null;
        $csrfPreserved = null;
        if ($sessionActive && is_string($activeIssuedToken)) {
            $sessionToken = $_SESSION['csrf_token'] ?? null;
            $csrfPreserved = is_string($sessionToken) && hash_equals($activeIssuedToken, $sessionToken);
        }
        $createdAtPreserved = null;
        $sessionKey = session_id();
        if ($sessionActive && $sessionKey !== '' && isset($createdAtBySession[$sessionKey], $_SESSION['created_at'])) {
            $createdAtPreserved = $createdAtBySession[$sessionKey] === $_SESSION['created_at'];
        }
        if ($sessionActive && $sessionKey !== '' && is_int($_SESSION['created_at'] ?? null)) {
            // Local comparison only; neither timestamps nor session IDs are emitted.
            $createdAtBySession[$sessionKey] = $_SESSION['created_at'];
        }
        if ($sessionActive) {
            session_write_close();
        }
        $_SESSION = [];

        $markerPreserved = null;
        $expectedMarker = $step['expected_marker'] ?? null;
        if ($expectedMarker !== null && !is_string($expectedMarker)) {
            throw new \RuntimeException('invalid workflow expected marker');
        }
        if (is_string($expectedMarker) && is_string($resolvedInput) && $resolvedInput !== '') {
            $file = rtrim($storagePath, '/\\') . '/sess_' . $resolvedInput;
            $markerPreserved = is_file($file)
                && str_contains((string)file_get_contents($file), $expectedMarker);
        }

        $jarFiles = [];
        foreach ($jars as $ref => $jar) {
            $jarFiles[$ref] = is_file(rtrim($storagePath, '/\\') . '/sess_' . $jar);
        }
        $responseBody = $response instanceof \OpenWealth\Http\Response ? $response->body() : '';
        $responseBody = preg_replace(
            '~(name="_csrf"\s+value=")[0-9a-f]{64}(")~i',
            '$1[REDACTED]$2',
            $responseBody
        ) ?? $responseBody;
        $out['workflow'][] = [
            'status' => $response instanceof \OpenWealth\Http\Response ? $response->status() : null,
            'headers' => $response instanceof \OpenWealth\Http\Response ? $response->headers() : [],
            'body' => $responseBody,
            'locale' => $locale,
            'locale_type' => $localeType,
            'csrf_preserved' => $csrfPreserved,
            'created_at_preserved' => $createdAtPreserved,
            'spy_calls' => $spyCalls,
            'session_active' => $sessionActive,
            'files_before' => $filesBefore,
            'files_after' => $sessionFileCount(),
            'jar_files' => $jarFiles,
            'session_id_changed' => $resolvedInput === null ? null : session_id() !== $resolvedInput,
            'marker_preserved' => $markerPreserved,
            'session_events' => \OpenWealth\Infrastructure\Session\ow_session_events(),
            'csrf' => $csrfEvidence[$activeTokenRef] ?? null,
            'plain' => $csrfEvidence['plain'] ?? null,
            'accessor_before' => $before,
            'accessor_after' => $after,
            'direct_validate' => $direct,
        ];
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
}

$json = (string)json_encode($out);
foreach ($issuedTokens as $token) {
    if (is_string($token) && $token !== '' && str_contains($json, $token)) {
        fwrite(STDERR, "issued token disclosure blocked\n");
        exit(3);
    }
}
if (preg_match('~name="_csrf"\s+value="[0-9a-f]{64}"~i', $json) === 1) {
    fwrite(STDERR, "unredacted form token disclosure blocked\n");
    exit(3);
}
echo $json;
