<?php
declare(strict_types=1);

$repoRoot = dirname(__DIR__, 4);
require $repoRoot . '/tests/bootstrap.php';
require $repoRoot . '/src/bootstrap.php';

use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\RouteWorkload;
use OpenWealth\Http\Router;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\SessionClosePort;
use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Infrastructure\Session\WorkingStateRevision;
use OpenWealth\Infrastructure\Session\WorkingStateStore;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateHarnessProtocol;

final class WorkingStateHarnessClose implements SessionClosePort
{
    public int $calls = 0;
    public int $warnings = 0;

    public function __construct(private readonly string $fault = 'none')
    {
    }

    public function close(): bool
    {
        $this->calls++;
        if ($this->fault === 'warning') {
            $this->warnings++;
            trigger_error('private-close-warning-canary', E_USER_WARNING);
        }
        $result = session_write_close();
        if ($this->fault === 'throw') {
            throw new \RuntimeException('private-close-exception-canary');
        }
        if ($this->fault === 'false') {
            return false;
        }
        return $result;
    }
}

function working_state_status(WorkingStateException $error): int
{
    return match ($error->reason()) {
        'revision_conflict', 'revision_overflow', 'session_closed' => 409,
        'method_not_allowed' => 405,
        'admission_required' => 403,
        'close_failed', 'close_warning' => 500,
        default => 422,
    };
}

/** @param array<string, mixed> $body */
function working_state_value(array $body, string $key): mixed
{
    return array_key_exists($key, $body) ? $body[$key] : null;
}

/**
 * Build a genuinely distinct request inside the isolated test process.
 *
 * @param array<string, mixed> $requestJob
 * @param array<string, mixed> $body
 */
function working_state_request(array $requestJob, array $body, string $rawBody): Request
{
    $server = [
        'REQUEST_METHOD' => is_string($requestJob['method'] ?? null) ? $requestJob['method'] : 'GET',
        'REQUEST_URI' => is_string($requestJob['path'] ?? null) ? $requestJob['path'] : '/',
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTPS' => 'on',
        'SERVER_PORT' => '443',
    ];
    if ($rawBody !== '') {
        $server['CONTENT_TYPE'] = 'application/json';
        $server['CONTENT_LENGTH'] = (string)strlen($rawBody);
    }
    if (is_string($requestJob['csrf_token'] ?? null) && $requestJob['csrf_token'] !== '') {
        $server['HTTP_X_CSRF_TOKEN'] = $requestJob['csrf_token'];
    }
    return Request::fromGlobals($server, [], $body, $rawBody);
}

/**
 * @param array<string, mixed> $job
 * @param array<string, mixed> $session
 */
function working_state_inject(array $job, array &$session): void
{
    $inject = $job['request']['inject'] ?? [];
    if (!is_array($inject)) {
        throw new \InvalidArgumentException('Invalid private injection');
    }
    if (array_key_exists('revision', $inject)) {
        $session['working_state']['revision'] = $inject['revision'];
    }
    if (isset($inject['top_level_key'])) {
        if (!is_string($inject['top_level_key'])) {
            throw new \InvalidArgumentException('Invalid private injection key');
        }
        $session[$inject['top_level_key']] = $inject['top_level_value'] ?? null;
    }
    if (isset($inject['nested_key'])) {
        if (!is_string($inject['nested_key'])) {
            throw new \InvalidArgumentException('Invalid private injection key');
        }
        $session['working_state'][$inject['nested_key']] = $inject['nested_value'] ?? null;
    }
    if (array_key_exists('snapshot_json', $inject)) {
        $session['working_state']['snapshot_json'] = $inject['snapshot_json'];
    }
    foreach (['created_at', 'last_activity'] as $timestamp) {
        if (array_key_exists($timestamp, $inject)) {
            if (!is_int($inject[$timestamp])) {
                throw new \InvalidArgumentException('Invalid private timestamp injection');
            }
            $session[$timestamp] = $inject[$timestamp];
        }
    }
}

function working_state_float_types_match(mixed $expected, mixed $actual): bool
{
    if (is_float($expected)) {
        return is_float($actual);
    }
    if (!is_array($expected)) {
        return true;
    }
    if (!is_array($actual)) {
        return false;
    }
    foreach ($expected as $key => $value) {
        if (!array_key_exists($key, $actual) || !working_state_float_types_match($value, $actual[$key])) {
            return false;
        }
    }
    return true;
}

function working_state_provenance_match(mixed $expected, mixed $actual, ?string $provenance = null): bool
{
    if ($provenance !== null) {
        return $expected === $provenance && $actual === $provenance;
    }
    if (!is_array($expected) || !is_array($actual)) {
        return true;
    }
    foreach ($expected as $key => $value) {
        if (!array_key_exists($key, $actual)) {
            return false;
        }
        if ($key === 'provenance') {
            if ($value !== $actual[$key]) {
                return false;
            }
        } elseif (!working_state_provenance_match($value, $actual[$key])) {
            return false;
        }
    }
    return true;
}

function working_state_unknown_match(mixed $expected, mixed $actual): bool
{
    if (!is_array($expected) || !is_array($actual)) {
        return true;
    }
    if (($expected['provenance'] ?? null) === 'unknown') {
        return ($expected['value'] ?? null) === null
            && ($actual['provenance'] ?? null) === 'unknown'
            && ($actual['value'] ?? null) === null;
    }
    foreach ($expected as $key => $value) {
        if (!array_key_exists($key, $actual) || !working_state_unknown_match($value, $actual[$key])) {
            return false;
        }
    }
    return true;
}

/** @return array{sessionFileCount: int, backupCount: int} */
function working_state_file_counts(string $store): array
{
    $files = glob(rtrim($store, '/\\') . '/sess_*');
    if ($files === false) {
        throw new \RuntimeException('Private file count failed');
    }
    $backups = 0;
    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($store, \FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $name = $file->getFilename();
        if (preg_match('/(?:~|\.(?:bak|backup|tmp|copy|old))$/i', $name) === 1) {
            $backups++;
        }
    }
    return ['sessionFileCount' => count($files), 'backupCount' => $backups];
}

/**
 * @param array{root: string, store: string, public: string, value: string} $scan
 * @return array{outsideCanaryHits: int, canaryInsideStoreCount: int, publicFileCount: int}
 */
function working_state_canary_scan(array $scan): array
{
    $root = realpath($scan['root']);
    $store = realpath($scan['store']);
    $public = realpath($scan['public']);
    if ($root === false || $store === false || $public === false || $scan['value'] === '') {
        throw new \RuntimeException('Private canary scan setup failed');
    }
    $outside = 0;
    $inside = 0;
    $publicFiles = 0;
    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $path = $file->getPathname();
        $inStore = str_starts_with($path, $store . DIRECTORY_SEPARATOR);
        $inPublic = str_starts_with($path, $public . DIRECTORY_SEPARATOR);
        if ($inPublic) {
            $publicFiles++;
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException('Private canary scan read failed');
        }
        if (str_contains($contents, $scan['value'])) {
            if ($inStore) {
                $inside++;
            } else {
                $outside++;
            }
        }
    }
    return [
        'outsideCanaryHits' => $outside,
        'canaryInsideStoreCount' => $inside,
        'publicFileCount' => $publicFiles,
    ];
}

try {
    $line = fgets(STDIN);
    if (!is_string($line)) {
        throw new \InvalidArgumentException('Private job is missing');
    }
    $job = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($job) || !is_array($job['config'] ?? null) || !is_array($job['request'] ?? null)) {
        throw new \InvalidArgumentException('Private job is invalid');
    }
    $requestJob = $job['request'];
    $base = require $repoRoot . '/config/app.php';
    $config = OpenWealth\mergeConfig($base, $job['config']);

    $_COOKIE = [];
    $_SESSION = [];
    $cookieName = session_name();
    if (is_string($requestJob['session_id'] ?? null) && $requestJob['session_id'] !== '') {
        $_COOKIE[$cookieName] = $requestJob['session_id'];
    }

    $body = is_array($requestJob['body'] ?? null) ? $requestJob['body'] : [];
    $rawBody = $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $request = working_state_request($requestJob, $body, $rawBody);

    $close = new WorkingStateHarnessClose(is_string($requestJob['close_fault'] ?? null) ? $requestJob['close_fault'] : 'none');
    $domainResult = null;
    $domainError = null;
    $beforeSession = null;
    $afterSession = null;
    $storeShared = false;
    $storeCalls = 0;
    $simulationCalls = 0;
    $lockReleasedAtSpy = false;
    $freshResponse = null;
    $previousHandlerCalls = 0;
    $nativeExpected = null;
    $nativeId = null;
    $resultReasonOverride = null;
    $resultCommitOverride = null;
    $distinctRequestObjects = false;
    $generationRotated = false;
    $providerShared = null;
    $controllerReached = false;

    $invoke = static function (callable $operation) use (
        &$domainResult, &$domainError, &$beforeSession, &$afterSession, &$storeCalls,
        &$previousHandlerCalls, &$nativeExpected, &$nativeId, $job
    ): Response {
        $storeCalls++;
        $beforeSession = $_SESSION;
        $probePrevious = ($job['request']['previous_handler_probe'] ?? false) === true;
        if ($probePrevious) {
            set_error_handler(static function () use (&$previousHandlerCalls): bool {
                $previousHandlerCalls++;
                return true;
            });
        }
        if (($job['request']['verify_native_close'] ?? false) === true) {
            $encoded = session_encode();
            if (!is_string($encoded)) {
                throw new \RuntimeException('Private native-session encoding failed');
            }
            $nativeExpected = $encoded;
            $nativeId = session_id();
        }
        try {
            $domainResult = $operation();
            return new Response(200);
        } catch (WorkingStateException $error) {
            $domainError = $error;
            return new Response(working_state_status($error));
        } finally {
            if ($probePrevious) {
                trigger_error('previous-handler-probe', E_USER_NOTICE);
                restore_error_handler();
            }
            $afterSession = $_SESSION;
        }
    };

    $registrar = static function (
        Router $router,
        Translator $translator,
        CsrfTokenProvider $csrfTokens,
        ?WorkingStateStore $store,
    ) use (
        $job, $invoke, $close, &$storeShared, &$simulationCalls, &$lockReleasedAtSpy,
        &$freshResponse, &$resultReasonOverride, &$resultCommitOverride,
        &$distinctRequestObjects, &$providerShared, &$controllerReached
    ): void {
        $storeShared = $store instanceof WorkingStateStore;
        $providerShared = $csrfTokens;
        if (!$storeShared) {
            throw new \RuntimeException('Shared working-state store was not composed');
        }
        $router->add('GET', '/csrf-form', static function () use ($csrfTokens): Response {
            $csrfTokens->token();
            return new Response(200);
        }, RouteWorkload::nonCalculation());

        // Slice 3A test-registrar-only probe: throws the private job's
        // allowlisted WorkingStateException DIRECTLY, without the harness
        // $invoke catch, so only the production kernel controller phase can
        // map it. The private boolean proves the controller was reached.
        $router->add('POST', '/working-state/controller-error', static function () use ($job, &$controllerReached): Response {
            $controllerReached = true;
            $reason = $job['request']['controller_error_reason'] ?? null;
            if (!is_string($reason)) {
                throw new \InvalidArgumentException('Invalid private controller-error reason');
            }
            $outcome = $job['request']['controller_error_outcome'] ?? 'REJECTED';
            if (!is_string($outcome) || !in_array($outcome, ['REJECTED', 'UNKNOWN'], true)) {
                throw new \InvalidArgumentException('Invalid private controller-error outcome');
            }
            // The constructor enforces the reason allowlist; the explicit
            // allowlisted outcome lets the probe prove outcome-header
            // passthrough end-to-end (store-natural inputs use UNKNOWN for
            // close failures, REJECTED otherwise).
            throw new WorkingStateException($reason, $outcome);
        }, RouteWorkload::nonCalculation());

        $router->add('GET', '/working-state/read', static function (Request $request) use ($store, $invoke, $job): Response {
            working_state_inject($job, $_SESSION);
            return $invoke(static fn (): array => $store->read(
                $request,
                working_state_value($request->body(), 'client_sequence')
            ));
        }, RouteWorkload::nonCalculation());

        $router->add('POST', '/working-state/simulate', static function (Request $request) use (
            $store, $invoke, $job, $close, &$simulationCalls, &$lockReleasedAtSpy, &$freshResponse
        ): Response {
            working_state_inject($job, $_SESSION);
            $body = $request->body();
            return $invoke(static function () use (
                $store, $request, $body, $job, $close, &$simulationCalls, &$lockReleasedAtSpy, &$freshResponse
            ): array {
                $state = $store->readForSimulation(
                    $request,
                    working_state_value($body, 'expected_revision'),
                    working_state_value($body, 'client_sequence')
                );
                $simulationCalls++;
                $lockReleasedAtSpy = session_status() === PHP_SESSION_NONE && $close->calls === 1;
                if (($job['request']['block_simulation'] ?? false) === true) {
                    echo WorkingStateHarnessProtocol::encode([
                        'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
                        'type' => 'event',
                        'event' => 'simulation_entered',
                        'revision' => $state['revision'],
                        'lockReleased' => $lockReleasedAtSpy,
                    ]), "\n";
                    flush();
                    $releaseLine = fgets(STDIN);
                    if (!is_string($releaseLine)) {
                        throw new \RuntimeException('Private simulation release is missing');
                    }
                    $release = json_decode($releaseLine, true, 8, JSON_THROW_ON_ERROR);
                    if (!is_array($release) || ($release['action'] ?? null) !== 'release') {
                        throw new \InvalidArgumentException('Private simulation release is invalid');
                    }
                    $freshResponse = WorkingStateRevision::isFresh(
                        $state['revision'],
                        $state['client_sequence'],
                        $release['latest_revision'] ?? null,
                        $release['latest_client_sequence'] ?? null
                    );
                }
                return $state;
            });
        }, RouteWorkload::nonCalculation());

        $router->add('POST', '/working-state/retry', static function (Request $request) use (
            $store, $invoke, &$resultReasonOverride, &$resultCommitOverride
        ): Response {
            $body = $request->body();
            try {
                $store->readForSimulation(
                    $request,
                    working_state_value($body, 'expected_revision'),
                    working_state_value($body, 'client_sequence')
                );
            } catch (WorkingStateException $first) {
                $resultReasonOverride = $first->reason();
                $resultCommitOverride = $first->outcome();
                return $invoke(static fn (): array => $store->write(
                    $request,
                    null,
                    'expert',
                    working_state_value($body, 'expected_revision'),
                    working_state_value($body, 'client_sequence') + 1
                ));
            }
            throw new \RuntimeException('Expected close failure was not observed');
        }, RouteWorkload::nonCalculation());

        $router->add('POST', '/working-state/reopen', static function (Request $request) use (
            $store, $invoke, $csrfTokens, $job, &$distinctRequestObjects
        ): Response {
            $body = $request->body();
            $store->readForSimulation(
                $request,
                working_state_value($body, 'expected_revision'),
                working_state_value($body, 'client_sequence')
            );
            if (!session_start()) {
                throw new \RuntimeException('Manual native reopen failed in test driver');
            }
            $csrfTokens->enterRequestScope();
            $distinctRequest = working_state_request($job['request'], $body, $request->rawBody());
            $distinctRequestObjects = $distinctRequest !== $request;
            return $invoke(static fn (): array => $store->write(
                $distinctRequest,
                null,
                'expert',
                working_state_value($body, 'expected_revision'),
                working_state_value($body, 'client_sequence') + 1
            ));
        }, RouteWorkload::nonCalculation());

        $write = static function (Request $request) use ($store, $invoke, $job): Response {
            working_state_inject($job, $_SESSION);
            $body = $request->body();
            return $invoke(static fn (): array => $store->write(
                $request,
                working_state_value($body, 'snapshot_json'),
                working_state_value($body, 'mode'),
                working_state_value($body, 'expected_revision'),
                working_state_value($body, 'client_sequence')
            ));
        };
        foreach (['GET', 'POST'] as $method) {
            $router->add($method, '/working-state/write', $write, RouteWorkload::nonCalculation());
        }

        $router->add('POST', '/working-state/seed', static function (Request $request) use ($job): Response {
            working_state_inject($job, $_SESSION);
            return new Response(200);
        }, RouteWorkload::nonCalculation());

        $router->add('POST', '/working-state/locale', static function (Request $request) use ($store, $invoke, $job): Response {
            working_state_inject($job, $_SESSION);
            $body = $request->body();
            return $invoke(static fn (): array => $store->selectLocale(
                $request,
                working_state_value($body, 'locale'),
                working_state_value($body, 'expected_revision'),
                working_state_value($body, 'client_sequence')
            ));
        }, RouteWorkload::nonCalculation());
    };

    $kernelRegistrar = $registrar;
    if (($requestJob['legacy_registrar'] ?? false) === true) {
        $kernelRegistrar = static function (
            Router $router,
            Translator $translator,
            CsrfTokenProvider $csrfTokens,
        ) use (&$storeShared): void {
            // Exactly three declared parameters; argument four is optional info.
            $store = func_get_arg(3) ?? null;
            $storeShared = $store instanceof WorkingStateStore;
            $router->add('GET', '/legacy-callback', static function () use ($csrfTokens): Response {
                $csrfTokens->token();
                return new Response(200);
            }, RouteWorkload::nonCalculation());
        };
    }
    $closeArgument = ($requestJob['native_close_default'] ?? false) === true ? null : $close;
    $kernel = OpenWealth\createKernel($config, $repoRoot, $kernelRegistrar, $closeArgument);
    $response = $kernel->handle($request);

    if (($requestJob['two_genuine_generations'] ?? false) === true) {
        if (!$providerShared instanceof CsrfTokenProvider) {
            throw new \RuntimeException('Shared CSRF provider was not composed');
        }
        $firstGeneration = $providerShared->requestGeneration();
        $secondJob = $requestJob['second_request'] ?? null;
        if (!is_array($secondJob)) {
            throw new \InvalidArgumentException('Private second request is missing');
        }
        $secondBody = is_array($secondJob['body'] ?? null) ? $secondJob['body'] : [];
        $secondRawBody = $secondBody === [] ? '' : json_encode(
            $secondBody,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        );
        $secondRequest = working_state_request($secondJob, $secondBody, $secondRawBody);
        $distinctRequestObjects = $secondRequest !== $request;
        $response = $kernel->handle($secondRequest);
        $secondGeneration = $providerShared->requestGeneration();
        $generationRotated = $firstGeneration !== $secondGeneration;
    }

    $state = is_array($domainResult) ? $domainResult : null;
    $rawWorking = isset($_SESSION['working_state']) && is_array($_SESSION['working_state'])
        ? $_SESSION['working_state']
        : [];
    $revision = is_array($state) && isset($state['revision']) ? $state['revision'] : ($rawWorking['revision'] ?? 0);
    $mode = is_array($state) && array_key_exists('mode', $state) ? $state['mode'] : ($rawWorking['mode'] ?? null);
    $locale = is_array($state) && isset($state['locale']) ? $state['locale'] : ($_SESSION['locale'] ?? null);
    $sequence = is_array($state) && isset($state['client_sequence'])
        ? $state['client_sequence']
        : working_state_value($body, 'client_sequence');
    // Canonical bytes are inspected only at the private native/test boundary,
    // never through the store's public result DTO.
    $snapshotJson = $rawWorking['snapshot_json'] ?? null;
    $snapshot = is_array($state) && isset($state['snapshot']) && $state['snapshot'] instanceof OpenWealth\Domain\Model\InputSnapshot
        ? $state['snapshot']
        : null;

    $result = [
        'httpStatus' => $response->status(),
        'revision' => is_int($revision) && $revision >= 0 && $revision <= 9007199254740991 ? $revision : 0,
        'mode' => in_array($mode, ['quick', 'expert'], true) ? $mode : null,
        'locale' => in_array($locale, ['de-DE', 'en-GB'], true) ? $locale : null,
        'clientSequence' => is_int($sequence) && $sequence >= 0 && $sequence <= 9007199254740991 ? $sequence : 0,
        'commit' => is_array($state) && isset($state['commit']) ? $state['commit'] : 'NOT_ATTEMPTED',
        'snapshotPresent' => $snapshot !== null || (is_string($snapshotJson) && $snapshotJson !== ''),
        'storeShared' => $storeShared,
        'storeCalls' => $storeCalls,
        'spyCalls' => $simulationCalls,
        'closeCalls' => $close->calls,
        'closeWarnings' => $close->warnings,
        'lockReleased' => $lockReleasedAtSpy,
        'sessionActive' => session_status() === PHP_SESSION_ACTIVE,
        'simulationPrevented' => $simulationCalls === 0 && $domainError instanceof WorkingStateException,
        'manualReopenRejected' => ($requestJob['path'] ?? null) === '/working-state/reopen'
            && $domainError instanceof WorkingStateException
            && $domainError->reason() === 'session_closed'
            && $distinctRequestObjects
            && session_status() === PHP_SESSION_ACTIVE
            && $close->calls === 1,
        'rawWarningReflected' => false,
        'topLevelKeyCount' => count($_SESSION),
        'workingStateKeyCount' => count($rawWorking),
    ];
    if (($requestJob['legacy_registrar'] ?? false) === true) {
        $result['legacyCallbackCompatible'] = $storeShared && $response->status() === 200;
    }
    if (is_bool($freshResponse)) {
        $result['fresh'] = $freshResponse;
    }
    if (($requestJob['path'] ?? null) === '/working-state/reopen'
        || ($requestJob['two_genuine_generations'] ?? false) === true
    ) {
        $result['distinctRequestObjects'] = $distinctRequestObjects;
    }
    if (($requestJob['two_genuine_generations'] ?? false) === true) {
        $result['generationRotated'] = $generationRotated;
    }
    if (($requestJob['observe_public_dto'] ?? false) === true) {
        $result['publicSnapshotJsonExcluded'] = !is_array($state)
            || !array_key_exists('snapshot_json', $state);
    }
    if (($requestJob['previous_handler_probe'] ?? false) === true) {
        $result['previousHandlerRestored'] = $previousHandlerCalls === 1;
    }

    $expectedJson = $requestJob['expected_json'] ?? null;
    $expectedSnapshot = $requestJob['expected_snapshot'] ?? null;
    if (is_string($expectedJson)) {
        $result['canonicalMatch'] = $snapshotJson === $expectedJson;
    }
    if (is_array($expectedSnapshot) && $snapshot !== null) {
        $actualSnapshot = $snapshot->toArray();
        $result['canonicalMatch'] = ($result['canonicalMatch'] ?? true) && $actualSnapshot === $expectedSnapshot;
        $result['floatTypesPreserved'] = working_state_float_types_match($expectedSnapshot, $actualSnapshot);
        $result['provenancePreserved'] = working_state_provenance_match($expectedSnapshot, $actualSnapshot);
        $result['unknownPreserved'] = working_state_unknown_match($expectedSnapshot, $actualSnapshot);
    }
    $forbiddenJson = $requestJob['forbidden_json'] ?? null;
    $forbiddenSnapshot = $requestJob['forbidden_snapshot'] ?? null;
    if (is_string($forbiddenJson)) {
        $result['crossClientIsolated'] = $snapshotJson !== $forbiddenJson
            && ($result['canonicalMatch'] ?? false);
        if (is_array($forbiddenSnapshot) && $snapshot !== null) {
            $result['crossClientIsolated'] = $result['crossClientIsolated']
                && $snapshot->toArray() !== $forbiddenSnapshot;
        }
    }
    if (array_key_exists('expected_revision_after', $requestJob)) {
        $result['revisionPreserved'] = $revision === $requestJob['expected_revision_after'];
    }
    if (($requestJob['observe_unchanged'] ?? false) === true && is_array($beforeSession) && is_array($afterSession)) {
        $result['sessionUnchanged'] = $beforeSession === $afterSession;
    }
    if (is_array($beforeSession) && is_array($afterSession)) {
        $result['timestampsPreserved'] = ($beforeSession['created_at'] ?? null) === ($afterSession['created_at'] ?? null)
            && ($beforeSession['last_activity'] ?? null) === ($afterSession['last_activity'] ?? null);
        $result['csrfPreserved'] = ($beforeSession['csrf_token'] ?? null) === ($afterSession['csrf_token'] ?? null);
    } elseif (is_string($requestJob['csrf_token'] ?? null)) {
        $result['csrfPreserved'] = ($_SESSION['csrf_token'] ?? null) === $requestJob['csrf_token'];
    }
    if (array_key_exists('expected_last_activity', $requestJob)) {
        $result['timestampsPreserved'] = ($_SESSION['last_activity'] ?? null) === $requestJob['expected_last_activity'];
    }

    try {
        $kernel->csrfToken();
        $result['csrfAccessRejected'] = false;
    } catch (\Throwable) {
        $result['csrfAccessRejected'] = true;
    }

    $params = session_get_cookie_params();
    $result['cookieSecure'] = ($params['secure'] ?? false) === true;
    $result['cookieHttpOnly'] = ($params['httponly'] ?? false) === true;
    $result['cookieSameSiteStrict'] = ($params['samesite'] ?? null) === 'Strict';
    $result['strictCookieOnly'] = ini_get('session.use_cookies') === '1'
        && ini_get('session.use_only_cookies') === '1'
        && ini_get('session.use_strict_mode') === '1'
        && ini_get('session.use_trans_sid') === '0';
    $storage = realpath($config['session']['storage_path']);
    $publicRoot = realpath($repoRoot . '/public');
    $result['privateStore'] = $storage !== false && $publicRoot !== false
        && !str_starts_with($storage, $publicRoot . DIRECTORY_SEPARATOR)
        && (fileperms($storage) & 0777) === 0700;
    $result += working_state_file_counts($config['session']['storage_path']);
    if (is_array($job['scan'] ?? null)) {
        $result += working_state_canary_scan($job['scan']);
    }
    if (is_string($nativeExpected) && is_string($nativeId) && $nativeId !== '') {
        $nativeBytes = file_get_contents($config['session']['storage_path'] . '/sess_' . $nativeId);
        if (!is_string($nativeBytes)) {
            throw new \RuntimeException('Private native close verification read failed');
        }
        $result['nativeCloseSerializedWholeSession'] = hash_equals($nativeExpected, $nativeBytes);
    }

    $presentedId = is_string($requestJob['session_id'] ?? null) ? $requestJob['session_id'] : null;
    if ($presentedId !== null && $presentedId !== '') {
        $actualId = session_id();
        $hasNativeId = $actualId !== '';
        $accepted = $hasNativeId && hash_equals($presentedId, $actualId);
        $regenerated = $hasNativeId && !$accepted;
        $retiredFiles = is_file($config['session']['storage_path'] . '/sess_' . $presentedId) ? 1 : 0;
        $result['presentedIdAccepted'] = $accepted;
        $result['idRegenerated'] = $regenerated;
        $result['retiredSessionFileCount'] = $retiredFiles;
        $result['retiredCookieRejected'] = $regenerated && $revision === 0
            && !($result['snapshotPresent'] ?? false) && $retiredFiles === 0;
        if (($requestJob['path'] ?? null) === '/logout') {
            $result['logoutCleanup'] = $retiredFiles === 0 && $_SESSION === [];
        }
    }
    if (($requestJob['expected_new_admission'] ?? false) === true) {
        $result['newAdmissionWriteAccepted'] = $response->status() === 200
            && ($result['presentedIdAccepted'] ?? false)
            && ($result['csrfPreserved'] ?? false)
            && $revision === 2;
    }
    $admissionCount = 0;
    $admissionFile = $config['workload']['storage_path'] . '/global.count';
    if (is_file($admissionFile)) {
        $admissionData = json_decode((string)file_get_contents($admissionFile), true);
        if (!is_array($admissionData) || !is_int($admissionData['count'] ?? null)) {
            throw new \RuntimeException('Private admission count is invalid');
        }
        $admissionCount = $admissionData['count'];
    }
    $result['admissionCount'] = $admissionCount;

    $decodedBody = json_decode($response->body(), true);
    if (is_array($decodedBody) && is_string($decodedBody['error']['code'] ?? null)) {
        $code = $decodedBody['error']['code'];
        if (in_array($code, [
            'csrf.token_missing', 'csrf.token_invalid', 'http.body_too_large',
            'http.invalid_json', 'http.json_depth_exceeded', 'session.post_start_failed',
            'session.cleanup_saturated', 'workload.rate_exceeded', 'validation.locale_invalid',
            'validation.working_state_invalid',
            // Slice 3A: fixed controller-phase working-state body codes.
            'working_state.invalid_snapshot', 'working_state.non_canonical_snapshot',
            'working_state.snapshot_too_large', 'working_state.revision_overflow',
            'working_state.invalid_revision', 'working_state.invalid_client_sequence',
            'working_state.invalid_state', 'working_state.method_not_allowed',
            'working_state.admission_required', 'working_state.invalid_mode',
            'working_state.invalid_locale', 'working_state.revision_conflict',
            'working_state.session_closed', 'working_state.close_failed',
            'working_state.close_warning',
        ], true)) {
            $result['httpError'] = $code;
        }
    }

    if (($requestJob['path'] ?? null) === '/working-state/controller-error') {
        // Slice 3A proof fields: fixed booleans computed from the ACTUAL
        // response, never from job input; no header values or message text
        // cross the redacted boundary. controllerPhaseMapped requires the
        // controller to have been reached, no harness-caught domain error,
        // and the actual fixed working-state response headers.
        $responseHeaders = $response->headers();
        $hasWorkingStateHeaders = is_string($responseHeaders['X-Working-State-Reason'] ?? null)
            && is_string($responseHeaders['X-Working-State-Outcome'] ?? null);
        $result['controllerPhaseMapped'] = $controllerReached
            && !($domainError instanceof WorkingStateException)
            && $hasWorkingStateHeaders;
        $csp = $responseHeaders['Content-Security-Policy'] ?? null;
        $cacheControl = $responseHeaders['Cache-Control'] ?? null;
        $result['securityHeadersPresent'] = is_string($csp) && str_contains($csp, 'frame-ancestors')
            && is_string($responseHeaders['Referrer-Policy'] ?? null)
            && ($responseHeaders['X-Content-Type-Options'] ?? null) === 'nosniff'
            && ($responseHeaders['X-Frame-Options'] ?? null) === 'DENY'
            && is_string($cacheControl) && str_contains($cacheControl, 'no-store')
            && (!$request->isSecure() || is_string($responseHeaders['Strict-Transport-Security'] ?? null));
    }

    $boundaryReason = $response->headers()['X-Working-State-Reason'] ?? null;
    $boundaryOutcome = $response->headers()['X-Working-State-Outcome'] ?? 'REJECTED';
    $hasBoundaryError = is_string($boundaryReason) && is_string($boundaryOutcome);
    if ($domainError instanceof WorkingStateException) {
        $result['reason'] = $domainError->reason();
    } elseif ($hasBoundaryError) {
        $result['reason'] = $boundaryReason;
    }
    if (is_string($resultReasonOverride)) {
        $result['reason'] = $resultReasonOverride;
    }
    if (is_string($resultCommitOverride)) {
        $result['commit'] = $resultCommitOverride;
    }
    $message = [
        'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
        'type' => 'result',
        'status' => $domainError instanceof WorkingStateException || $hasBoundaryError || $response->status() >= 500 ? 'ERROR' : 'OK',
        'result' => $result,
    ];
    if ($domainError instanceof WorkingStateException) {
        $message['error'] = ['category' => $domainError->reason(), 'outcome' => $domainError->outcome()];
    } elseif ($hasBoundaryError) {
        $message['error'] = ['category' => $boundaryReason, 'outcome' => $boundaryOutcome];
    } elseif ($response->status() >= 500) {
        $message['error'] = ['category' => 'harness_error', 'outcome' => 'UNKNOWN'];
    }

    $credentials = [
        'session_id' => session_id() !== '' ? session_id() : null,
        'csrf_token' => isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : null,
    ];
    file_put_contents('php://fd/3', json_encode($credentials, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    echo WorkingStateHarnessProtocol::encode($message), "\n";
    exit(0);
} catch (\Throwable) {
    $message = [
        'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
        'type' => 'result',
        'status' => 'ERROR',
        'error' => ['category' => 'harness_error', 'outcome' => 'UNKNOWN'],
        'result' => ['httpStatus' => 500],
    ];
    file_put_contents('php://fd/3', '{"session_id":null,"csrf_token":null}');
    echo WorkingStateHarnessProtocol::encode($message), "\n";
    exit(2);
}
