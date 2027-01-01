<?php
declare(strict_types=1);

namespace OpenWealth;

require_once __DIR__ . '/autoload.php';

use OpenWealth\Application\Controller\ErrorController;
use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Kernel;
use OpenWealth\Http\Middleware\CsrfMiddleware;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\SecurityHeadersMiddleware;
use OpenWealth\Http\Middleware\SessionBoundaryMiddleware;
use OpenWealth\Http\Middleware\SessionMiddleware;
use OpenWealth\Http\Middleware\WorkloadDescriptorValidator;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;
use OpenWealth\Http\NotFoundHandler;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\RouteWorkload;
use OpenWealth\Http\Router;
use OpenWealth\Http\ViewRenderer;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;
use OpenWealth\Infrastructure\Security\WorkloadCounterStore;
use OpenWealth\Infrastructure\Security\WorkloadHashKey;
use OpenWealth\Infrastructure\Session\SessionCleanup;
use OpenWealth\Infrastructure\Session\SessionClosePort;
use OpenWealth\Infrastructure\Session\SessionConfig;
use OpenWealth\Infrastructure\Session\WorkingStateCodec;
use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Infrastructure\Session\WorkingStateStore;

/**
 * Clearly labeled NON-PRODUCTION key for workload client hashing. It may be
 * selected ONLY by an explicit development configuration
 * (app.environment === 'development') when no override exists — never
 * silently in production (review round 1, Important 3). Alias of the
 * contract class (fix round 2, ADR-0012) kept for backward compatibility.
 */
const DEV_WORKLOAD_HASH_KEY = WorkloadHashKey::DEVELOPMENT_KEY;

/**
 * Known-public key material that must never be used outside explicit
 * development, even when explicitly configured: the labeled development key
 * above and the previously committed public fallback key (review round 1,
 * Important 3 — the committed key must never be selected, silently or
 * otherwise, in production). Alias of the contract class (ADR-0012).
 *
 * @var list<string>
 */
const REFUSED_PUBLIC_HASH_KEYS = WorkloadHashKey::REFUSED_PUBLIC_KEYS;

/**
 * Composition root (M2 Task 1; ADR-0011 and ADR-0013–0015).
 * Exact order: config/autoload → bounded raw-body read (precedes admission;
 * admission does not precede literally all work) → every-request counter
 * admission (outermost kernel stage, before ANY session side effect) → ONE
 * shared budget covering validation/coordination/cleanup/apply-start/identity/
 * maximum-rollback/releases → coordinated native start + checked release →
 * session expiry → admitted CSRF request scope → security headers/HTTPS redirect → request limits
 * (owns JSON decoding at the configured depth; its rejections return at that
 * stage and do NOT reach routing) → router (matching 404/405 first, then
 * matched-route descriptor validation, then CSRF validation) → controller.
 * Form token issuance is available only inside that admitted controller scope.
 * Composition failures are contained by
 * safeErrorResponse(); pipeline throwables by the kernel boundary, which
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
 * Read AT MOST $maxBytes + 1 bytes from an application-owned stream. The +1
 * byte lets the request-limit stage detect oversize (strlen > max_body_bytes)
 * while this read stays bounded (review round 1, Critical 1). This does not
 * bound or prevent SAPI parsing/allocation before the front controller.
 *
 * Fix round 2, Minor 1: an I/O fault must NEVER silently become a valid
 * empty body — on current PHP a failed underlying read surfaces as a notice
 * plus an empty string (probed on PHP 8.6.1/macOS: write-only descriptor ->
 * errno=9), so the read runs inside a scoped error handler that converts
 * any read-time error into a RuntimeException. run()'s safe outer boundary
 * contains the throw as a decorated 500. The exception message is fixed
 * text (no paths, no underlying error text).
 *
 * @param resource $stream
 */
function readBounded($stream, int $maxBytes): string
{
    $readError = null;
    set_error_handler(static function (int $errno, string $errstr) use (&$readError): bool {
        $readError = $errstr;
        return true; // suppress normal handling; the caller throws below
    });
    try {
        $data = stream_get_contents($stream, $maxBytes + 1);
    } finally {
        restore_error_handler();
    }
    if ($readError !== null || $data === false) {
        throw new \RuntimeException('raw request body read failed; failing closed');
    }
    return $data;
}

/**
 * Read the raw request body with an application-owned hard bound. SAPI
 * parsing may already have occurred. Wrong-typed or non-positive
 * http.max_body_bytes fails closed instead of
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
        // Fix round 2, Minor 1: an open failure is an I/O fault, not an
        // empty body — throw so the safe outer boundary returns a contained
        // 500. (Not triggerable with php://input on the CLI SAPI; the
        // read-failure path itself is proven via readBounded's tests.)
        throw new \RuntimeException('raw request body stream cannot be opened; failing closed');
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
        if (!is_array($override)) {
            // Fix round 2, Minor 6: a malformed local override must fail
            // closed instead of being silently treated as absent (which
            // would leave base security configuration silently in force).
            throw new \RuntimeException('config/local.php must return an array; failing closed');
        }
        $config = mergeConfig($config, $override);
    }
    return $config;
}

/**
 * Strict positive-integer read: an ABSENT key falls back to the documented
 * default, but a present-but-wrong-typed or non-positive value fails closed
 * with InvalidArgumentException instead of being silently substituted
 * (review round 1, Important 4).
 *
 * @param array<string, mixed> $section
 */
function strictPositiveInt(array $section, string $key, int $default, string $prefix): int
{
    if (!array_key_exists($key, $section)) {
        return $default;
    }
    $value = $section[$key];
    if (!is_int($value) || $value <= 0) {
        throw new \InvalidArgumentException("{$prefix}.{$key} must be a positive integer");
    }
    return $value;
}

/**
 * Build the workload counter store with strict configuration reads. The
 * storage directory must be private (exactly 0700, runtime-user-owned,
 * symlink-safe) and outside the public web root (review round 1,
 * Important 4).
 *
 * @param array<string, mixed> $config full application config (uses 'workload')
 */
function buildWorkloadCounterStore(array $config, string $projectRoot): WorkloadCounterStore
{
    $workload = $config['workload'] ?? [];
    if (!is_array($workload)) {
        throw new \InvalidArgumentException('workload config section must be an array');
    }

    $storagePath = $workload['storage_path'] ?? $projectRoot . '/storage/workload';
    if (!is_string($storagePath) || trim($storagePath) === '') {
        throw new \InvalidArgumentException('workload.storage_path must be a non-empty string');
    }
    $storagePath = trim($storagePath);
    if (!str_starts_with($storagePath, '/') && preg_match('/^[A-Za-z]:[\\\\\\\\\\/]/', $storagePath) !== 1) {
        // Relative paths resolve against the project root, never against the
        // public web root or the current working directory.
        $storagePath = rtrim($projectRoot, '/\\') . '/' . $storagePath;
    }

    return new WorkloadCounterStore(
        $storagePath,
        strictPositiveInt($workload, 'window_seconds', 60, 'workload'),
        strictPositiveInt($workload, 'client_limit', 100, 'workload'),
        strictPositiveInt($workload, 'global_limit', 1000, 'workload'),
        strictPositiveInt($workload, 'max_client_buckets', 1000, 'workload'),
        $projectRoot . '/public'
    );
}

/**
 * Resolve the HMAC key for workload client pseudonyms, fail-closed outside
 * explicit development (review round 1, Important 3; encoding contract
 * tightened in fix round 2, Important 7 / ADR-0012).
 *
 * Override sources, in priority order: the configured
 * workload.client_hash_key, the OPENWEALTH_WORKLOAD_HASH_KEY environment
 * variable, and the gitignored config/secrets.php (workload_hash_key).
 *
 * - environment 'development' (explicit only): a contract-format override,
 *   or the clearly labeled DEV_WORKLOAD_HASH_KEY when no override exists.
 *   A malformed override throws — no silent fallback.
 * - any other environment (production default): an override of EXACTLY 64
 *   lowercase hex characters (32 bytes from random_bytes(32)) is REQUIRED;
 *   the labeled development key and known-public material are refused.
 *   Missing, empty, short or malformed configuration throws — the committed
 *   public key is never silently selected.
 *
 * HONESTY RULE (ADR-0012): the format check is FORMAT/LENGTH validation
 * only. Entropy cannot be proven from the encoded string; operators MUST
 * generate keys with the CSPRNG generator (bin/generate-workload-key or
 * WorkloadHashKey::generate()). Nothing here verifies entropy.
 *
 * @param array<string, mixed> $config full application config
 */
function resolveWorkloadHashKey(array $config, string $projectRoot): string
{
    $app = $config['app'] ?? [];
    if (!is_array($app)) {
        throw new \InvalidArgumentException('app config section must be an array');
    }
    $environment = $app['environment'] ?? 'production';
    if (!is_string($environment) || $environment === '') {
        throw new \InvalidArgumentException('app.environment must be a non-empty string');
    }

    $workload = $config['workload'] ?? [];
    if (!is_array($workload)) {
        throw new \InvalidArgumentException('workload config section must be an array');
    }
    $configured = $workload['client_hash_key'] ?? null;
    if ($configured !== null && (!is_string($configured) || $configured === '')) {
        throw new \InvalidArgumentException('workload.client_hash_key must be a non-empty string when set');
    }

    $override = $configured;
    if ($override === null) {
        $env = getenv('OPENWEALTH_WORKLOAD_HASH_KEY');
        $override = is_string($env) && $env !== '' ? $env : null;
    }
    if ($override === null) {
        $secretsFile = rtrim($projectRoot, '/\\') . '/config/secrets.php';
        if (is_file($secretsFile)) {
            // Fix round 3 (re-review Minor 2): a malformed secrets file must
            // throw instead of being converted to null — which previously let
            // an explicit development configuration silently select the
            // labeled development key. The file exists to provide the key, so
            // it must return an array with a non-empty string candidate.
            $secrets = require $secretsFile;
            if (!is_array($secrets)) {
                throw new \RuntimeException('config/secrets.php must return an array; failing closed');
            }
            $candidate = $secrets['workload_hash_key'] ?? null;
            if (!is_string($candidate) || $candidate === '') {
                throw new \RuntimeException('config/secrets.php must provide a non-empty string workload_hash_key; failing closed');
            }
            $override = $candidate;
        }
    }

    // Fix round 2 (Important 7 / ADR-0012): strict encoding contract.
    // FORMAT/length validation only — entropy comes from the CSPRNG
    // generator (bin/generate-workload-key), never from these checks.
    $isDevelopment = $environment === 'development';
    if ($override === null) {
        if ($isDevelopment) {
            // Only an explicit development configuration may use the clearly
            // labeled non-production key.
            return WorkloadHashKey::DEVELOPMENT_KEY;
        }
        throw new \RuntimeException(
            'workload.client_hash_key requires a 64-lowercase-hex override (32 bytes from random_bytes(32); '
            . 'generate with bin/generate-workload-key) outside explicit development; failing closed'
        );
    }
    if (WorkloadHashKey::isLabeledDevelopmentKey($override)) {
        if ($isDevelopment) {
            return $override;
        }
        throw new \RuntimeException('the labeled development key is refused outside explicit development; failing closed');
    }
    if (in_array($override, WorkloadHashKey::REFUSED_PUBLIC_KEYS, true)) {
        throw new \RuntimeException('known-public key material is refused; failing closed');
    }
    if (!WorkloadHashKey::isProductionFormat($override)) {
        throw new \RuntimeException(
            'workload.client_hash_key must be exactly 64 lowercase hex characters (32 bytes from random_bytes(32); '
            . 'generate with bin/generate-workload-key). Format validation cannot prove entropy — operators must '
            . 'use the CSPRNG generator (ADR-0012); failing closed'
        );
    }
    return $override;
}

/**
 * Build the kernel. Validates EVERYTHING fail-closed at composition time
 * (session storage boundary, workload storage, HMAC key) WITHOUT any side
 * effect, then composes the pipeline. The native session is started per
 * request INSIDE the pipeline — after the every-request admission — by the
 * pre-session boundary stage (fix round 3, Risk A / ADR-0013), never here.
 * Task 1 default routes: GET / (localized home) and POST /logout (destroys
 * the session). All route text comes from the translation dictionaries.
 *
 * @param array<string, mixed> $config
 * @param null|callable(Router, Translator, CsrfTokenProvider, WorkingStateStore): void $registerRoutes optional additional routes; legacy three-argument callbacks remain compatible
 * @param SessionClosePort|null $sessionClose scoped native-close substitution for isolated failure tests
 */
function createKernel(array $config, string $projectRoot, ?callable $registerRoutes = null, ?SessionClosePort $sessionClose = null): Kernel
{
    // Validate EVERYTHING fail-closed before routes are enabled — with NO
    // side effects: session storage boundary (no session_start here), the
    // workload counter store and the HMAC key.
    $sessionConfig = SessionConfig::fromArray($config, $projectRoot, $projectRoot . '/public');
    $store = buildWorkloadCounterStore($config, $projectRoot);
    $hashKey = resolveWorkloadHashKey($config, $projectRoot);
    $sessionConfig->validateStorage();

    $app = is_array($config['app'] ?? null) ? $config['app'] : [];
    $locale = $app['default_locale'] ?? 'de-DE';
    if (!is_string($locale)) {
        throw new \RuntimeException('app.default_locale must be a string');
    }
    $locales = new LocaleNegotiator($locale);
    $translator = new Translator($locales, $projectRoot . '/translations');
    $errorTemplate = $projectRoot . '/templates/error.php';
    // One shared contained renderer for the existing Translator graph (slice
    // 3C1): home/logout pages and every error document render through it.
    $renderer = new ViewRenderer($projectRoot . '/templates', $translator);

    $sessionMiddleware = new SessionMiddleware($sessionConfig);
    $csrfTokens = new CsrfTokenProvider();
    $snapshotCodec = new JsonSnapshotCodec();
    $snapshotValidator = new InputSnapshotValidator(
        new InputLimits(),
        new AcquisitionDerivation(new AcquisitionCostCalculator())
    );
    $workingStateStore = new WorkingStateStore(
        new WorkingStateCodec($snapshotValidator, $snapshotCodec),
        $csrfTokens,
        $locales,
        $sessionClose
    );
    $workingStateBoundaryGuard = static function (Request $request) use ($workingStateStore): void {
        // Non-array state is invalid on EVERY path, including exact logout.
        if (!is_array($_SESSION)) {
            throw new WorkingStateException('invalid_state');
        }

        // Only array-valued working-state validation is bypassed for the exact
        // logout route so valid-CSRF logout can destroy corrupt array state.
        // Expiry cleanup has already run; CSRF/destruction remain enforced.
        if ($request->method() === 'POST' && $request->path() === '/logout') {
            return;
        }

        // The storage increment opts in its explicit /working-state/ surface
        // and every request resuming a working_state. Legacy Task 1 routes
        // without that state keep their existing compatibility behavior.
        if (str_starts_with($request->path(), '/working-state/')
            || array_key_exists('working_state', $_SESSION)
        ) {
            $workingStateStore->validateBeforeExpiry();
        }
    };
    // Fix rounds 3–5 (ADR-0013–0015): the pre-session boundary runs INSIDE
    // the pipeline after admission. It starts the session while holding the
    // coordination lock, checks release, completes expiry, then enters the
    // shared CSRF request scope. Composition only validates, never starts.
    $sessionBoundary = new SessionBoundaryMiddleware(
        $sessionConfig,
        new SessionCleanup($sessionConfig),
        $sessionMiddleware,
        $csrfTokens,
        $translator,
        null,
        $workingStateBoundaryGuard
    );

    $router = new Router(new NotFoundHandler($translator, $errorTemplate, $renderer), $translator);
    // Fix round 2 (ADR-0011): routes declare explicit matched-route workload
    // metadata. Task 1 ships no calculation route; Tasks 4/8 declare
    // RouteWorkload::calculation($extractor) on every calculation method.
    $router->add('GET', '/', static function (Request $request) use ($translator, $renderer, $csrfTokens): Response {
        $body = $renderer->render('layout.php', [
            'title' => $translator->trans('route.home.title'),
            'heading' => $translator->trans('route.home.heading'),
            'contentTemplate' => 'page.php',
            'contentVariables' => [
                'csrfToken' => $csrfTokens->token(),
                'languageLabel' => $translator->trans('navigation.language'),
                'languageSwitchLabel' => $translator->trans('navigation.language_switch'),
                'localeDeLabel' => $translator->trans('locale.de-DE'),
                'localeEnLabel' => $translator->trans('locale.en-GB'),
                'locale' => $translator->locale(),
            ],
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    }, RouteWorkload::nonCalculation());
    $router->add('POST', '/locale', static function (Request $request) use ($locales, $translator): Response {
        $selected = $request->body()['locale'] ?? null;
        if (!is_string($selected) || $selected === '') {
            return ErrorResponse::localized(422, 'validation.locale_invalid', $translator);
        }
        try {
            $locales->select($selected);
        } catch (\InvalidArgumentException) {
            return ErrorResponse::localized(422, 'validation.locale_invalid', $translator);
        }
        return new Response(303, ['Location' => '/'], '');
    }, RouteWorkload::nonCalculation());
    $router->add('POST', '/logout', static function (Request $request) use ($sessionMiddleware, $translator, $renderer): Response {
        $sessionMiddleware->destroyCurrentSession();
        // Logout omits every form/token variable: no fresh token is issued
        // after session destruction and no locale form is rendered.
        $body = $renderer->render('layout.php', [
            'title' => $translator->trans('route.home.title'),
            'heading' => $translator->trans('route.logout.confirmation'),
            'contentTemplate' => 'page.php',
            'contentVariables' => [],
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $body);
    }, RouteWorkload::nonCalculation());

    if ($registerRoutes !== null) {
        // PHP userland callbacks ignore extra declared arguments, so existing
        // three-argument registrars keep working while new routes receive the
        // one shared working-state graph as argument four.
        $registerRoutes($router, $translator, $csrfTokens, $workingStateStore);
    }

    // Inject the resolved HMAC key into the config copy the middleware sees
    // (the file config carries null; resolution happened above, fail-closed).
    // Translators are optional constructor dependencies (fix round 2 Minor 4)
    // — the reserved '_translator' config key is removed.
    $workloadSection = is_array($config['workload'] ?? null) ? $config['workload'] : [];
    $workloadSection['client_hash_key'] = $hashKey;
    $kernelConfig = $config;
    $kernelConfig['workload'] = $workloadSection;

    return new Kernel(
        $sessionBoundary,
        new SecurityHeadersMiddleware($kernelConfig),
        new RequestLimitMiddleware($kernelConfig, $translator),
        new WorkloadLimitMiddleware($kernelConfig, $store, $translator),
        new WorkloadDescriptorValidator($kernelConfig, $translator),
        $router,
        new CsrfMiddleware($translator, $csrfTokens),
        new ErrorController($translator, 500, $errorTemplate, $renderer),
        $csrfTokens,
        $translator
    );
}

/**
 * Application entry: build the request from globals, run the pipeline, and
 * return the response.
 *
 * Exact order (ADR-0011 and ADR-0013–0015 — this list is the authoritative
 * statement; earlier wording claiming that request-limit rejections "flow
 * through routing" was false and is removed):
 *   1. configuration load/merge and fail-closed composition validation
 *      (no side effects),
 *   2. BOUNDED application raw-body read (at most http.max_body_bytes + 1
 *      bytes) — this read precedes admission; admission does not precede
 *      literally all work, and prior SAPI parsing requires host post_max_size,
 *   3. exactly ONE counter admission (WorkloadLimitMiddleware, outermost
 *      kernel stage) — before ANY session side effect,
 *   4. ONE shared budget C covering validation, coordination, cleanup,
 *      apply/ini read-back, start reserve, identity/maximum-rollback and releases
 *      (PRE_START SATURATED; POST_START contained 503 with rollback telemetry),
 *   5. coordinated native session_start while holding the lock → checked release
 *      → session expiry (idle/absolute) → admitted CSRF scope,
 *   6. HTTPS enforcement redirect,
 *   7. request limits (size before parse, configured-depth JSON decode) —
 *      these rejections return at this stage and do NOT reach routing,
 *   8. route matching (404/405) → matched-route descriptor validation →
 *      CSRF validation → controller (token issuance only inside this scope).
 *
 * A request rejected at admission (429/503) creates NO session file and performs
 * NO session cleanup. Pre-start saturation/I/O failure creates no session file and
 * no controller call; cleanup work already performed is charged and reported
 * truthfully. Post-start identity/release/expiry failure returns a contained 503,
 * prevents CSRF/controller execution and attempts classification-aware rollback;
 * simultaneous rollback failure reports FAILED/UNKNOWN without claiming final
 * session/file state. Composition and downstream throwables remain contained by
 * the safe outer boundary: a decorated, localized 500 that discloses no paths,
 * class names, SQL or stack traces.
 *
 * @param array<string, mixed> $server
 * @param array<string, mixed> $query
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $configOverride merged over the file config (tests)
 * @param null|callable(Router, Translator, CsrfTokenProvider, WorkingStateStore): void $registerRoutes optional additional routes; argument four carries the shared store and legacy three-argument callbacks remain compatible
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
            // Bounded application read; SAPI parsing may already have occurred.
            $rawBody = readRawBody($config);
        }
        $request = Request::fromGlobals(
            $server,
            $query,
            $post,
            $rawBody,
            isset($_FILES) && is_array($_FILES) && $_FILES !== []
        );
        return createKernel($config, $projectRoot, $registerRoutes)->handle($request);
    } catch (\Throwable) {
        return safeErrorResponse($projectRoot, $config, $server, $query, $post, $rawBody ?? '');
    }
}

/**
 * Safe outer error boundary for failures that happen before or outside the
 * kernel (configuration loading, storage setup, request building). Session
 * initialisation now happens INSIDE the pipeline (fix round 3, Risk A), so
 * its failures are contained by the kernel boundary instead.
 * Never discloses the underlying throwable: no paths, class names, SQL,
 * secrets or stack traces. Every branch decorates the response with the
 * mandatory security/no-store headers; the last-resort branch needs no
 * configuration, dictionary or template at all. When the shared ViewRenderer
 * is safely available, error documents render through the contained layout
 * path (slice 3C1); any renderer construction or rendering failure falls
 * through to the next branch, ending at the fixed last-resort response.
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
        $locales = new LocaleNegotiator($locale);
        $locales->beginRequest($request->header('Accept-Language'));
        $translator = new Translator($locales, $projectRoot . '/translations');
        // Shared renderer when safely available (slice 3C1); construction or
        // rendering failures are contained by the branch chain below, never
        // reaching the caller as an uncontained error or diagnostic leak.
        $renderer = null;
        try {
            $renderer = new ViewRenderer($projectRoot . '/templates', $translator);
        } catch (\Throwable) {
            $renderer = null;
        }
        $response = (new ErrorController($translator, 500, $projectRoot . '/templates/error.php', $renderer))($request);
        return (new SecurityHeadersMiddleware($config))->decorate($response, $request);
    } catch (\Throwable) {
        try {
            // Last-resort localized boundary: fixed locale, minimal safe
            // configuration (no redirect, canonical host localhost).
            $translator = new Translator('de-DE', $projectRoot . '/translations');
            $renderer = null;
            try {
                $renderer = new ViewRenderer($projectRoot . '/templates', $translator);
            } catch (\Throwable) {
                $renderer = null;
            }
            $response = (new ErrorController($translator, 500, $projectRoot . '/templates/error.php', $renderer))($request);
            $fallbackConfig = [
                'app' => ['canonical_host' => 'localhost'],
                'security' => ['force_https' => false],
            ];
            return (new SecurityHeadersMiddleware($fallbackConfig))->decorate($response, $request);
        } catch (\Throwable) {
            // Last resort: no template, dictionary or configuration — an
            // empty body that discloses nothing, carrying the COMPLETE
            // mandatory security/no-store header set with fixed safe values
            // (fix round 2, Important 5). HSTS only on secure requests,
            // mirroring SecurityHeadersMiddleware::decorate().
            $headers = [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Security-Policy' => SecurityHeadersMiddleware::DEFAULT_CONTENT_SECURITY_POLICY,
                'Referrer-Policy' => SecurityHeadersMiddleware::DEFAULT_REFERRER_POLICY,
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Cache-Control' => 'no-store',
            ];
            if ($request->isSecure()) {
                $headers['Strict-Transport-Security'] = SecurityHeadersMiddleware::STRICT_TRANSPORT_SECURITY;
            }
            return new Response(500, $headers, '');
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
