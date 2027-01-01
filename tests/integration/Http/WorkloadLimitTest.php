<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Middleware\WorkloadDescriptorValidator;
use OpenWealth\Http\Middleware\WorkloadLimitMiddleware;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\RouteWorkload;
use OpenWealth\Http\WorkDescriptorExtractor;
use OpenWealth\Infrastructure\Security\WorkloadCounterStore;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Workload admission integration tests (M2 Task 1, slice 1B; reworked in
 * fix round 2, ADR-0011).
 *
 * Covers request body/JSON-depth limits (413), calculation work bounds with
 * checked arithmetic (422, via WorkloadDescriptorValidator against explicit
 * matched-route metadata), every-request counter admission (429 + Retry-After
 * / 503 via WorkloadLimitMiddleware), bucket capacity, atomic parallel
 * counter updates, and forged forwarding headers. Every early rejection
 * proves zero engine calls via a spy callable at the application boundary;
 * no financial engine is implemented or called in this task.
 *
 * Note: the project test runner does not support setUp/tearDown, so each
 * test cleans up its temporary directories in a finally block.
 */
final class WorkloadLimitTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testBodyAndJsonLimitsRejectBeforeController(): void
    {
        try {
            $middleware = new RequestLimitMiddleware($this->config($this->http(['max_body_bytes' => 100, 'max_json_depth' => 4]), $this->workload($this->tempDir())));
            $engineCalls = 0;
            $next = $this->spy($engineCalls);

            // Below the body limit: passes through to the controller boundary.
            $response = $middleware->handle($this->request('POST', '/calculate', [], str_repeat('a', 99)), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(1, $engineCalls);

            // Exactly at the body limit: still allowed.
            $response = $middleware->handle($this->request('POST', '/calculate', [], str_repeat('a', 100)), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(2, $engineCalls);

            // One byte above: 413 before any controller work.
            $response = $middleware->handle($this->request('POST', '/calculate', [], str_repeat('a', 101)), $next);
            $this->assertErrorResponse($response, 413, 'http.body_too_large');
            $this->assertSame(2, $engineCalls, 'oversized body must make zero engine calls');

            // JSON nesting below/at the depth limit: allowed.
            $response = $middleware->handle($this->request('POST', '/calculate', $this->nested(3), 'a=1'), $next);
            $this->assertSame(200, $response->status());
            $response = $middleware->handle($this->request('POST', '/calculate', $this->nested(4), 'a=1'), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(4, $engineCalls);

            // One level above: 413 before any controller work.
            $response = $middleware->handle($this->request('POST', '/calculate', $this->nested(5), 'a=1'), $next);
            $this->assertErrorResponse($response, 413, 'http.json_depth_exceeded');
            $this->assertSame(4, $engineCalls, 'excessive JSON depth must make zero engine calls');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCalculationWorkBoundsUseCheckedArithmetic(): void
    {
        try {
            // The committed config/app.php must carry the documented defaults.
            $appConfig = $this->appConfig();
            $this->assertSame(65536, $appConfig['http']['max_body_bytes'] ?? null);
            $this->assertSame(32, $appConfig['http']['max_json_depth'] ?? null);
            $this->assertSame(1800, $appConfig['session']['idle_seconds'] ?? null);
            $this->assertSame(28800, $appConfig['session']['absolute_seconds'] ?? null);
            $this->assertSame(100, $appConfig['session']['cleanup_batch'] ?? null);
            $this->assertSame(100.0, $appConfig['workload']['max_abs_rate'] ?? null);
            $this->assertSame(600, $appConfig['workload']['max_term_months'] ?? null);
            $this->assertSame(1000, $appConfig['workload']['max_event_items'] ?? null);
            $this->assertSame(20, $appConfig['workload']['max_scenarios'] ?? null);
            $this->assertSame(1000000, $appConfig['workload']['max_total_units'] ?? null);
            $this->assertSame(60, $appConfig['workload']['window_seconds'] ?? null);
            $this->assertSame(100, $appConfig['workload']['client_limit'] ?? null);
            $this->assertSame(1000, $appConfig['workload']['global_limit'] ?? null);
            $this->assertSame(1000, $appConfig['workload']['max_client_buckets'] ?? null);

            // Immediate-pass characterization (fix round 1, Minor 3 declared
            // fix): the committed cookie flags, storage paths, key default and
            // route declarations are NOW regression-pinned too — the original
            // report overstated this as already pinned for the numeric values
            // only. These assertions pass against the committed config as it
            // stands after fix rounds 1–4 and pin it against regression.
            $projectRoot = dirname(__DIR__, 3);
            $this->assertSame(true, $appConfig['session']['cookie_secure'] ?? null);
            $this->assertSame(true, $appConfig['session']['cookie_httponly'] ?? null);
            $this->assertSame('Strict', $appConfig['session']['cookie_samesite'] ?? null);
            $this->assertSame($projectRoot . '/storage/sessions', $appConfig['session']['storage_path'] ?? null);
            $this->assertSame($projectRoot . '/storage/workload', $appConfig['workload']['storage_path'] ?? null);
            $this->assertFalse(str_starts_with((string)$appConfig['session']['storage_path'], $projectRoot . '/public'), 'session storage must be outside public/');
            $this->assertFalse(str_starts_with((string)$appConfig['workload']['storage_path'], $projectRoot . '/public'), 'workload storage must be outside public/');
            $this->assertTrue(array_key_exists('client_hash_key', $appConfig['workload'] ?? []), 'the key slot must exist explicitly');
            $this->assertNull($appConfig['workload']['client_hash_key'], 'no silent public key default may be committed');
            // Fix round 2 (ADR-0011 contract correction): route classification
            // moved from config path lists to explicit MATCHED-ROUTE metadata,
            // so the committed config must NOT classify routes by path.
            $this->assertFalse(array_key_exists('non_calculation_paths', $appConfig['workload'] ?? []), 'path-based route classification was superseded by matched-route metadata (ADR-0011)');

            $dir = $this->tempDir();
            $config = $this->config($this->http(), $this->workload($dir));
            // Fix round 2 (Important 1/6, ADR-0011): calculation bounds are
            // validated by the WorkloadDescriptorValidator against explicit
            // MATCHED-ROUTE metadata — separate from every-request counter
            // admission (WorkloadLimitMiddleware) and from routing.
            $validator = new WorkloadDescriptorValidator($config);
            $calcRoute = RouteWorkload::calculation($this->bodyScenariosExtractor());

            $expectAllowed = function (array $body) use ($validator, $calcRoute): void {
                $response = $validator->validate($this->request('POST', '/calculate', $body, ''), $calcRoute);
                $this->assertNull($response, 'expected allowed for ' . json_encode($body) . ' got ' . ($response?->status() . ' ' . $response?->body()));
            };
            $expectRejected = function (array $body, string $code) use ($validator, $calcRoute): void {
                $response = $validator->validate($this->request('POST', '/calculate', $body, ''), $calcRoute);
                $this->assertErrorResponse($response, 422, $code);
            };

            // Fix round 2 (ADR-0011): a body whose extractor finds no work
            // descriptor on a calculation-declared route is REJECTED, never
            // passed through. This replaces the old pass-through pin.
            $expectRejected(['unrelated' => 'value'], 'workload.invalid_calculation');

            // Scenario count: at the limit allowed, above rejected.
            $expectAllowed(['scenarios' => array_fill(0, 20, ['term_months' => 1])]);
            $expectRejected(['scenarios' => array_fill(0, 21, ['term_months' => 1])], 'workload.too_many_scenarios');
            $expectRejected(['scenarios' => 'not-an-array'], 'workload.invalid_calculation');
            $expectRejected(['scenarios' => ['not-an-array']], 'workload.invalid_calculation');

            // Term months: integer within 1..600.
            $expectAllowed(['scenarios' => [['term_months' => 600]]]);
            $expectAllowed(['scenarios' => [['term_months' => 1]]]);
            $expectRejected(['scenarios' => [['term_months' => 601]]], 'workload.term_out_of_range');
            $expectRejected(['scenarios' => [['term_months' => 0]]], 'workload.term_out_of_range');
            $expectRejected(['scenarios' => [['term_months' => -5]]], 'workload.term_out_of_range');
            $expectRejected(['scenarios' => [['term_months' => '360']]], 'workload.term_out_of_range');
            $expectRejected(['scenarios' => [['term_months' => 10.5]]], 'workload.term_out_of_range');
            $expectRejected(['scenarios' => [['term_months' => null]]], 'workload.term_out_of_range');
            // Checked arithmetic: an enormous term must be rejected cleanly,
            // never wrapped or overflowed into an allowed work computation.
            $expectRejected(['scenarios' => [['term_months' => PHP_INT_MAX, 'items' => [1, 2, 3]]]], 'workload.term_out_of_range');

            // Annual rate: finite, absolute value within the ceiling.
            $expectAllowed(['scenarios' => [['annual_rate' => 100.0]]]);
            $expectAllowed(['scenarios' => [['annual_rate' => -100.0]]]);
            $expectAllowed(['scenarios' => [['annual_rate' => 0]]]);
            $expectRejected(['scenarios' => [['annual_rate' => 100.1]]], 'workload.rate_out_of_range');
            $expectRejected(['scenarios' => [['annual_rate' => -100.1]]], 'workload.rate_out_of_range');
            $expectRejected(['scenarios' => [['annual_rate' => NAN]]], 'workload.rate_out_of_range');
            $expectRejected(['scenarios' => [['annual_rate' => INF]]], 'workload.rate_out_of_range');
            $expectRejected(['scenarios' => [['annual_rate' => '4.8']]], 'workload.rate_out_of_range');

            // Amounts: integer cents inside the MonetaryMath envelope.
            $expectAllowed(['scenarios' => [['amounts' => [MonetaryMath::MAX_CENTS, -MonetaryMath::MAX_CENTS, 0]]]]);
            $expectRejected(['scenarios' => [['amounts' => [MonetaryMath::MAX_CENTS + 1]]]], 'workload.amount_out_of_range');
            $expectRejected(['scenarios' => [['amounts' => [-MonetaryMath::MAX_CENTS - 1]]]], 'workload.amount_out_of_range');
            $expectRejected(['scenarios' => [['amounts' => ['100']]]], 'workload.amount_out_of_range');
            $expectRejected(['scenarios' => [['amounts' => [1.5]]]], 'workload.amount_out_of_range');
            $expectRejected(['scenarios' => [['amounts' => 'not-an-array']]], 'workload.invalid_calculation');

            // Dates: valid ISO calendar dates only.
            $expectAllowed(['scenarios' => [['dates' => ['2027-02-28', '2028-02-29']]]]);
            $expectRejected(['scenarios' => [['dates' => ['2027-02-30']]]], 'workload.invalid_date');
            $expectRejected(['scenarios' => [['dates' => ['2027-13-01']]]], 'workload.invalid_date');
            $expectRejected(['scenarios' => [['dates' => ['not-a-date']]]], 'workload.invalid_date');
            $expectRejected(['scenarios' => [['dates' => ['2027-2-3']]]], 'workload.invalid_date');
            $expectRejected(['scenarios' => [['dates' => [20270101]]]], 'workload.invalid_date');

            // Event/item counts: combined per scenario within the bound.
            $expectAllowed(['scenarios' => [['items' => array_fill(0, 600, []), 'events' => array_fill(0, 400, [])]]]);
            $expectRejected(['scenarios' => [['items' => array_fill(0, 600, []), 'events' => array_fill(0, 401, [])]]], 'workload.too_many_items');
            $expectRejected(['scenarios' => [['items' => 'not-an-array']]], 'workload.invalid_calculation');

            // Total scenario x month x item work with checked arithmetic.
            $expectAllowed(['scenarios' => [['term_months' => 600, 'items' => array_fill(0, 1000, [])]]]); // 600 000
            $expectRejected(['scenarios' => [
                ['term_months' => 600, 'items' => array_fill(0, 1000, [])],
                ['term_months' => 600, 'items' => array_fill(0, 1000, [])],
            ]], 'workload.work_exceeded'); // 1 200 000 > 1 000 000
            // Exactly at the total-work ceiling: allowed.
            $expectAllowed(['scenarios' => [
                ['term_months' => 500, 'items' => array_fill(0, 1000, [])],
                ['term_months' => 500, 'items' => array_fill(0, 1000, [])],
            ]]); // exactly 1 000 000
            // One month above the ceiling (within per-scenario bounds): rejected before any allocation.
            $expectRejected(['scenarios' => [
                ['term_months' => 500, 'items' => array_fill(0, 1000, [])],
                ['term_months' => 501, 'items' => array_fill(0, 1000, [])],
            ]], 'workload.work_exceeded'); // 1 001 000 > 1 000 000
            // Top-level (unwrapped) descriptor shapes are not accepted:
            // calculation routes require their declared work descriptor
            // (matched-route metadata contract, fix round 2 ADR-0011).
            $expectRejected(['term_months' => 601], 'workload.invalid_calculation');
            $expectAllowed(['scenarios' => [['term_months' => 12, 'items' => [[], []]]]]);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testClientAndGlobalThrottlesReturn429WithRetryAfter(): void
    {
        try {
            $dir = $this->tempDir();
            // Client throttle: 3 requests per window per client.
            $store = new WorkloadCounterStore($dir, 60, 3, 1000, 10);
            $middleware = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir)), $store);
            $engineCalls = 0;
            $next = $this->spy($engineCalls);

            for ($i = 1; $i <= 3; $i++) {
                $response = $middleware->handle($this->request('GET', '/', [], '', '198.51.100.1'), $next);
                $this->assertSame(200, $response->status(), "request {$i} at/below the client limit must be allowed");
            }
            $this->assertSame(3, $engineCalls);

            // The 4th request from the same client inside the window: 429.
            $response = $middleware->handle($this->request('GET', '/', [], '', '198.51.100.1'), $next);
            $this->assertErrorResponse($response, 429, 'workload.rate_exceeded');
            $retryAfter = $response->headers()['Retry-After'] ?? null;
            $this->assertTrue(is_string($retryAfter) && ctype_digit($retryAfter), 'Retry-After must be present and numeric');
            $this->assertTrue((int)$retryAfter >= 1 && (int)$retryAfter <= 60, 'Retry-After must be within the window');
            $this->assertSame(3, $engineCalls, 'throttled request must make zero engine calls');

            // A different client has its own bucket and is allowed.
            $response = $middleware->handle($this->request('GET', '/', [], '', '198.51.100.2'), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(4, $engineCalls);

            // Global throttle: 3 requests per window across all clients.
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 100, 3, 10);
            $middleware2 = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir2)), $store2);
            $engineCalls2 = 0;
            $next2 = $this->spy($engineCalls2);
            for ($i = 1; $i <= 3; $i++) {
                $response = $middleware2->handle($this->request('GET', '/', [], '', "192.0.2.{$i}"), $next2);
                $this->assertSame(200, $response->status(), "global request {$i} at/below the limit must be allowed");
            }
            $response = $middleware2->handle($this->request('GET', '/', [], '', '192.0.2.99'), $next2);
            $this->assertErrorResponse($response, 429, 'workload.rate_exceeded');
            $this->assertTrue(isset($response->headers()['Retry-After']));
            $this->assertSame(3, $engineCalls2, 'globally throttled request must make zero engine calls');

            // Window expiry resets the counters (store-level, deterministic now).
            $now = time();
            $store3 = new WorkloadCounterStore($this->tempDir(), 60, 1, 100, 10);
            $key = hash('sha256', 'client-x');
            $this->assertTrue($store3->consume($key, $now)->allowed());
            $this->assertFalse($store3->consume($key, $now)->allowed(), 'second request in the same window must be throttled');
            $decision = $store3->consume($key, $now + 61);
            $this->assertTrue($decision->allowed(), 'a new window must reset the client counter');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCapacityReturns503AndEarlyRejectionMakesZeroEngineCalls(): void
    {
        try {
            $dir = $this->tempDir();
            // Bucket capacity: at most 2 distinct client buckets.
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 2);
            $middleware = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir)), $store);
            $engineCalls = 0;
            $next = $this->spy($engineCalls);

            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.1'), $next);
            $this->assertSame(200, $response->status());
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.2'), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(2, $engineCalls);

            // A third distinct client exceeds the bucket capacity: 503.
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.3'), $next);
            $this->assertErrorResponse($response, 503, 'workload.capacity_exceeded');
            $this->assertSame(2, $engineCalls, 'capacity rejection must make zero engine calls');

            // Existing clients are still served (subject to their own limits).
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.1'), $next);
            $this->assertSame(200, $response->status());
            $this->assertSame(3, $engineCalls);

            // The store never holds more bucket files than the configured ceiling.
            $bucketFiles = glob($dir . '/client_*.count') ?: [];
            $this->assertSame(2, count($bucketFiles), 'bucket files must be bounded by max_client_buckets');

            // Expired windows free capacity again (store-level, deterministic now).
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 100, 1000, 1);
            $now = time();
            $this->assertTrue($store2->consume(hash('sha256', 'a'), $now)->allowed());
            $capacity = $store2->consume(hash('sha256', 'b'), $now);
            $this->assertTrue($capacity->capacityExceeded(), 'second distinct client must hit the capacity ceiling');
            $this->assertFalse($capacity->allowed());
            $this->assertTrue($store2->consume(hash('sha256', 'b'), $now + 61)->allowed(), 'expired buckets must free capacity in a new window');

            // Every early-rejection status makes zero engine calls (re-assert the
            // full rejection matrix at the application boundary).
            $dir3 = $this->tempDir();
            $store3 = new WorkloadCounterStore($dir3, 60, 1, 1000, 1);
            $middleware3 = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir3)), $store3);
            $limitMiddleware = new RequestLimitMiddleware($this->config($this->http(['max_body_bytes' => 10]), $this->workload($dir3)));
            $calls = 0;
            $spy = $this->spy($calls);
            // 413 via request limits
            $limitMiddleware->handle($this->request('POST', '/', [], str_repeat('x', 11)), $spy);
            // 422 via matched-route descriptor validation (zero engine calls:
            // the validator never invokes the engine boundary)
            $validator = new WorkloadDescriptorValidator($this->config($this->http(), $this->workload($dir3)));
            $response = $validator->validate(
                $this->request('POST', '/', ['scenarios' => [['term_months' => 99999]]], ''),
                RouteWorkload::calculation($this->bodyScenariosExtractor())
            );
            $this->assertErrorResponse($response, 422, 'workload.term_out_of_range');
            // 429 via client throttle (first request consumes the single allowance)
            $middleware3->handle($this->request('GET', '/', [], '', '203.0.113.9'), $spy);
            $middleware3->handle($this->request('GET', '/', [], '', '203.0.113.9'), $spy);
            // 503 via capacity (second distinct client)
            $middleware3->handle($this->request('GET', '/', [], '', '203.0.113.10'), $spy);
            $this->assertSame(1, $calls, 'only the single allowed request may reach the engine boundary');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testParallelCounterUpdatesAreAtomicAndBounded(): void
    {
        try {
            // Variant A: four parallel processes hammer ONE client bucket with a
            // limit of 50. Exactly 50 consumes may be allowed across all
            // processes; lost updates would allow more.
            $dirA = $this->tempDir();
            $now = time();
            $keyA = hash('sha256', 'shared-client');
            $jobs = [];
            for ($i = 0; $i < 4; $i++) {
                $jobs[] = $this->workloadJob($dirA, 60, 50, 10000, 10, $keyA, $now, 25);
            }
            $results = $this->runParallel($jobs);
            $allowed = 0;
            $rejected = 0;
            foreach ($results as $result) {
                $this->assertNull($result['threw'], 'parallel consume must not throw: ' . json_encode($result['threw']));
                $allowed += $result['allowed'];
                $rejected += $result['rejected'];
            }
            $this->assertSame(50, $allowed, 'atomic counters must allow exactly the client limit across parallel processes');
            $this->assertSame(50, $rejected, 'the remaining parallel consumes must be throttled');
            $global = $this->readCounter($dirA . '/global.count');
            $this->assertSame(50, $global['count'], 'global counter must equal the exact number of allowed consumes');
            $buckets = glob($dirA . '/client_*.count') ?: [];
            $this->assertSame(1, count($buckets));
            $bucket = $this->readCounter($buckets[0]);
            $this->assertSame(50, $bucket['count'], 'client bucket must hold the exact allowed count');

            // One more consume in the same window is throttled with Retry-After.
            $store = new WorkloadCounterStore($dirA, 60, 50, 10000, 10);
            $decision = $store->consume($keyA, $now);
            $this->assertFalse($decision->allowed());
            $this->assertTrue($decision->retryAfterSeconds() >= 1);

            // Variant B: six parallel processes with distinct clients and high
            // limits: every consume is allowed and counted exactly once.
            $dirB = $this->tempDir();
            $jobs = [];
            for ($i = 0; $i < 6; $i++) {
                $jobs[] = $this->workloadJob($dirB, 60, 1000, 1000, 10, hash('sha256', "client-{$i}"), $now, 20);
            }
            $results = $this->runParallel($jobs);
            $allowed = 0;
            foreach ($results as $result) {
                $this->assertNull($result['threw']);
                $allowed += $result['allowed'];
            }
            $this->assertSame(120, $allowed, 'all parallel consumes within limits must be allowed');
            $global = $this->readCounter($dirB . '/global.count');
            $this->assertSame(120, $global['count'], 'no lost updates across parallel processes');
            $buckets = glob($dirB . '/client_*.count') ?: [];
            $this->assertSame(6, count($buckets), 'one bounded bucket file per distinct client');
            foreach ($buckets as $bucketFile) {
                $this->assertSame(20, $this->readCounter($bucketFile)['count']);
            }

            // Bounded storage: counter files stay tiny and few.
            foreach (glob($dirB . '/*.count') ?: [] as $file) {
                $this->assertTrue(filesize($file) < 200, 'counter files must be bounded in size: ' . basename($file));
            }
            $allFiles = glob($dirB . '/*') ?: [];
            $this->assertTrue(count($allFiles) <= 1 + 1 + 10, 'store files must be bounded by the bucket ceiling');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testForwardedHeadersAreIgnoredWithoutTrustedProxy(): void
    {
        try {
            $dir = $this->tempDir();
            // Default configuration: no trusted proxies, client limit 2.
            $store = new WorkloadCounterStore($dir, 60, 2, 1000, 10);
            $middleware = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir)), $store);
            $engineCalls = 0;
            $next = $this->spy($engineCalls);

            // Same remote address with three different forged X-Forwarded-For
            // values must share ONE bucket: the third request is throttled.
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.7', ['X-Forwarded-For' => '1.1.1.1']), $next);
            $this->assertSame(200, $response->status());
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.7', ['X-Forwarded-For' => '2.2.2.2']), $next);
            $this->assertSame(200, $response->status());
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.7', ['X-Forwarded-For' => '3.3.3.3']), $next);
            $this->assertErrorResponse($response, 429, 'workload.rate_exceeded');
            $this->assertSame(2, $engineCalls, 'forged forwarding headers must not evade the client limit');

            // A different remote address is a different client even with the
            // same forged header.
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.8', ['X-Forwarded-For' => '1.1.1.1']), $next);
            $this->assertSame(200, $response->status());

            // No raw IP address may appear in any counter file.
            foreach (glob($dir . '/*') ?: [] as $file) {
                $contents = (string)file_get_contents($file);
                foreach (['203.0.113.7', '203.0.113.8', '1.1.1.1', '2.2.2.2', '3.3.3.3'] as $ip) {
                    $this->assertFalse(str_contains($contents, $ip), "raw IP {$ip} must never be stored in " . basename($file));
                }
            }

            // The store structurally refuses non-hash client keys (raw IPs).
            $this->assertThrows(
                static fn() => $store->consume('203.0.113.7', time()),
                \InvalidArgumentException::class,
                'raw IP client keys must be refused'
            );

            // With an explicitly configured trusted proxy the forwarded address
            // is honoured (rightmost untrusted entry wins).
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 1, 1000, 10);
            $config2 = $this->config($this->http(), $this->workload($dir2, ['trusted_proxies' => ['10.0.0.1', '10.0.0.2']]));
            $middleware2 = new WorkloadLimitMiddleware($config2, $store2);
            $calls2 = 0;
            $next2 = $this->spy($calls2);
            // Trusted proxy 10.0.0.1 forwards for two different clients.
            $response = $middleware2->handle($this->request('GET', '/', [], '', '10.0.0.1', ['X-Forwarded-For' => '198.51.100.9, 10.0.0.2']), $next2);
            $this->assertSame(200, $response->status());
            $response = $middleware2->handle($this->request('GET', '/', [], '', '10.0.0.1', ['X-Forwarded-For' => '198.51.100.10, 10.0.0.2']), $next2);
            $this->assertSame(200, $response->status(), 'distinct forwarded clients behind a trusted proxy get distinct buckets');
            // The first forwarded client is now at its limit of 1.
            $response = $middleware2->handle($this->request('GET', '/', [], '', '10.0.0.1', ['X-Forwarded-For' => '198.51.100.9, 10.0.0.2']), $next2);
            $this->assertErrorResponse($response, 429, 'workload.rate_exceeded');
            $this->assertSame(2, $calls2);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    // ------------------------------------------------------------------
    // Fix round 1 (Important 3/4/5): fail-closed key, storage and corruption
    // ------------------------------------------------------------------

    public function testShortHashKeysAreRejected(): void
    {
        try {
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 10);
            // Keyed pseudonymity requires the encoding contract: exactly 64
            // lowercase hex (32 bytes from random_bytes(32)) or the clearly
            // labeled development key (fix round 2, Important 7 / ADR-0012).
            // FORMAT validation only — entropy comes from the CSPRNG
            // generator, not from these checks. Known-public keys are
            // additionally refused by the bootstrap resolution (BootstrapTest).
            $shortConfig = $this->config($this->http(), $this->workload($dir, ['client_hash_key' => 'short']));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($shortConfig, $store),
                \InvalidArgumentException::class
            );
            $emptyConfig = $this->config($this->http(), $this->workload($dir, ['client_hash_key' => '']));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($emptyConfig, $store),
                \InvalidArgumentException::class
            );
            $boundaryConfig = $this->config($this->http(), $this->workload($dir, ['client_hash_key' => str_repeat('x', 31)]));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($boundaryConfig, $store),
                \InvalidArgumentException::class,
                '31 characters must be refused'
            );
            // The old >= 32 character floor is tightened: a 40-character
            // non-hex key that the previous floor accepted is now refused.
            $oldFloorConfig = $this->config($this->http(), $this->workload($dir, ['client_hash_key' => str_repeat('k', 40)]));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($oldFloorConfig, $store),
                \InvalidArgumentException::class,
                'a 40-character non-hex key must be refused under the 64-lowercase-hex contract'
            );
            // The controller's 32-character repeated-a probe is refused.
            $probeConfig = $this->config($this->http(), $this->workload($dir, ['client_hash_key' => str_repeat('a', 32)]));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($probeConfig, $store),
                \InvalidArgumentException::class,
                'the 32-character repeated-a probe must be refused'
            );
            // A contract-format key (64 lowercase hex) is accepted.
            $middleware = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir)), $store);
            $this->assertTrue($middleware instanceof WorkloadLimitMiddleware);

            // Fix round 3 (re-review Minor 2): DIRECT construction must refuse
            // the labeled development key outside an explicit development
            // environment (the composition resolver already refuses it; direct
            // consumers must not bypass that guarantee).
            $devKeyConfig = $this->config($this->http(), $this->workload($dir, [
                'client_hash_key' => \OpenWealth\Infrastructure\Security\WorkloadHashKey::DEVELOPMENT_KEY,
            ]));
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($devKeyConfig, $store),
                \InvalidArgumentException::class,
                'the labeled development key must be refused without an explicit development environment'
            );
            // ...but it remains usable with an EXPLICIT development environment.
            $devEnvConfig = $this->config($this->http(), $this->workload($dir, [
                'client_hash_key' => \OpenWealth\Infrastructure\Security\WorkloadHashKey::DEVELOPMENT_KEY,
            ]));
            $devEnvConfig['app'] = ['environment' => 'development'];
            $devMiddleware = new WorkloadLimitMiddleware($devEnvConfig, $store);
            $this->assertTrue($devMiddleware instanceof WorkloadLimitMiddleware, 'explicit development may use the labeled key');
            // A production environment explicitly refusing it:
            $prodEnvConfig = $this->config($this->http(), $this->workload($dir, [
                'client_hash_key' => \OpenWealth\Infrastructure\Security\WorkloadHashKey::DEVELOPMENT_KEY,
            ]));
            $prodEnvConfig['app'] = ['environment' => 'production'];
            $this->assertThrows(
                static fn() => new WorkloadLimitMiddleware($prodEnvConfig, $store),
                \InvalidArgumentException::class,
                'the labeled development key must be refused in an explicit production environment'
            );
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testStoreConstructorEnforcesPrivateStorageOutsidePublic(): void
    {
        try {
            $base = $this->tempDir();

            // Non-private directory modes are refused (exactly 0700 required).
            foreach ([0755, 0770, 0777] as $mode) {
                $dir = $base . '/mode_' . decoct($mode);
                mkdir($dir, 0700);
                chmod($dir, $mode);
                $this->assertThrows(
                    static fn() => new WorkloadCounterStore($dir, 60, 1, 1, 1),
                    \RuntimeException::class,
                    sprintf('mode %o must be refused', $mode)
                );
            }

            // Symlinked storage directory is refused.
            $real = $base . '/real';
            mkdir($real, 0700);
            $link = $base . '/link';
            symlink($real, $link);
            $this->assertThrows(
                static fn() => new WorkloadCounterStore($link, 60, 1, 1, 1),
                \RuntimeException::class
            );

            // Symlinked parent directory is refused.
            $parent = $base . '/parent';
            mkdir($parent, 0700);
            mkdir($parent . '/inside', 0700);
            $parentLink = $base . '/parentlink';
            symlink($parent, $parentLink);
            $this->assertThrows(
                static fn() => new WorkloadCounterStore($parentLink . '/inside', 60, 1, 1, 1),
                \RuntimeException::class
            );

            // Storage inside the public web root is refused when the public
            // root is known; outside it is accepted.
            $projectRoot = $base . '/proj';
            mkdir($projectRoot . '/public', 0755, true);
            mkdir($projectRoot . '/public/work', 0700);
            $this->assertThrows(
                static fn() => new WorkloadCounterStore($projectRoot . '/public/work', 60, 1, 1, 1, $projectRoot . '/public'),
                \RuntimeException::class
            );
            $outside = $base . '/outside';
            mkdir($outside, 0700);
            $store = new WorkloadCounterStore($outside, 60, 1, 1, 1, $projectRoot . '/public');
            $this->assertTrue($store instanceof WorkloadCounterStore);

            // The pinned 5-argument construction remains valid (no public root
            // known: containment check skipped, privacy checks still enforced).
            // DEFERRED Minor (fix round 2, re-review Minor 5) — recorded ruling:
            // the addendum pins this backward-compatibility contract and the
            // composition root (bootstrap buildWorkloadCounterStore) ALWAYS
            // supplies the public root, so direct 5-argument consumers accept
            // the containment-check skip by documented contract. Recorded in
            // docs/execution-ledger.md and the fix-round-2 report; not silently
            // ignored.
            $store = new WorkloadCounterStore($outside, 60, 1, 1, 1);
            $this->assertTrue($store instanceof WorkloadCounterStore);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCorruptCountersFailClosedWithoutDestroyingEvidence(): void
    {
        try {
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 10);
            $now = time();
            $windowStart = intdiv($now, 60) * 60;
            $clientKey = str_repeat('a', 64);
            $clientFile = $dir . '/client_' . $clientKey . '.count';
            $globalFile = $dir . '/global.count';

            // Baseline: a clean consume works.
            $this->assertTrue($store->consume($clientKey, $now)->allowed());

            $corruptCases = [
                'garbage bytes' => "\x00\x01\x02not-json",
                'negative count' => (string)json_encode(['window' => $windowStart, 'count' => -5]),
                'negative window' => (string)json_encode(['window' => -1, 'count' => 1]),
                'extra key' => (string)json_encode(['window' => $windowStart, 'count' => 1, 'admin' => true]),
                'missing key' => (string)json_encode(['window' => $windowStart]),
                'wrong type' => (string)json_encode(['window' => (string)$windowStart, 'count' => 1]),
                'oversize file' => str_repeat(' ', 300),
            ];

            foreach ($corruptCases as $label => $contents) {
                // Corrupt GLOBAL counter: closed decision, no budget, file
                // untouched (operator forensics), recovery after removal.
                file_put_contents($globalFile, $contents);
                $decision = $store->consume($clientKey, $now);
                $this->assertTrue($decision->capacityExceeded(), "corrupt global counter ({$label}) must fail closed");
                $this->assertFalse($decision->allowed(), "corrupt global counter ({$label}) must not grant budget");
                $this->assertSame($contents, file_get_contents($globalFile), "corrupt global file ({$label}) must not be modified or deleted");
                unlink($globalFile);
                $this->assertTrue($store->consume($clientKey, $now)->allowed(), "operator removal recovers service ({$label})");

                // Corrupt CLIENT bucket: same fail-closed behaviour.
                file_put_contents($clientFile, $contents);
                $decision = $store->consume($clientKey, $now);
                $this->assertTrue($decision->capacityExceeded(), "corrupt client counter ({$label}) must fail closed");
                $this->assertFalse($decision->allowed(), "corrupt client counter ({$label}) must not grant budget");
                $this->assertSame($contents, file_get_contents($clientFile), "corrupt client file ({$label}) must not be modified or deleted");
                unlink($clientFile);
                $this->assertTrue($store->consume($clientKey, $now)->allowed(), "operator removal recovers service (client {$label})");
            }

            // An EXPIRED-window bucket that is also corrupt must still fail
            // closed and must NOT be silently unlinked (evidence preserved).
            $oldWindow = $windowStart - 60;
            $stale = (string)json_encode(['window' => $oldWindow, 'count' => -1]);
            file_put_contents($clientFile, $stale);
            $decision = $store->consume($clientKey, $now);
            $this->assertTrue($decision->capacityExceeded(), 'expired-but-corrupt bucket must fail closed');
            $this->assertSame($stale, file_get_contents($clientFile), 'expired-but-corrupt bucket must not be silently deleted');
            unlink($clientFile);
            $this->assertTrue($store->consume($clientKey, $now)->allowed());

            // A well-formed EXPIRED bucket (of a DIFFERENT client, so no fresh
            // bucket is recreated at the same path) is cleaned up normally.
            $otherKey = str_repeat('c', 64);
            $otherFile = $dir . '/client_' . $otherKey . '.count';
            file_put_contents($otherFile, (string)json_encode(['window' => $oldWindow, 'count' => 3]));
            $this->assertTrue($store->consume($clientKey, $now)->allowed());
            $this->assertFalse(is_file($otherFile), 'well-formed expired buckets are removed on sight');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 4) — controller probe reproduction: directory
     * enumeration failure must produce a closed 503/error decision and must
     * NEVER be treated as an empty store (which granted a fresh client
     * budget). The store is locked to owner write/execute (0300) after one
     * successful consume: the lock and known files stay writable/readable,
     * but directory enumeration fails.
     */
    public function testStoreEnumerationFailureFailsClosedWithoutFreshBudget(): void
    {
        try {
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 1, 10, 10);
            $now = time();
            $key = hash('sha256', 'probe-client');
            $this->assertTrue($store->consume($key, $now)->allowed(), 'first consume must be allowed');

            chmod($dir, 0300);
            clearstatcache();
            try {
                $second = $store->consume($key, $now);
                $this->assertFalse($second->allowed(), 'enumeration failure must never grant a fresh client budget');
                $this->assertTrue($second->capacityExceeded(), 'enumeration failure must produce a closed 503/error decision');

                // The closed decision surfaces as 503 at the middleware boundary
                // with zero engine calls.
                $middleware = new WorkloadLimitMiddleware($this->config($this->http(), $this->workload($dir)), $store);
                $calls = 0;
                $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.77'), $this->spy($calls));
                $this->assertErrorResponse($response, 503, 'workload.capacity_exceeded');
                $this->assertSame(0, $calls, 'closed admission must make zero engine calls');
            } finally {
                chmod($dir, 0700);
                clearstatcache();
            }

            // Recovery: with enumeration restored, the exhausted client limit
            // (1) still throttles — no budget was reset by the adverse path.
            $after = $store->consume($key, $now);
            $this->assertFalse($after->allowed(), 'the client limit must still be exhausted after recovery');
            $this->assertFalse($after->capacityExceeded(), 'recovery is a normal throttle, not an error');
            $this->assertSame(['window' => intdiv($now, 60) * 60, 'count' => 1], $this->readCounter($dir . '/client_' . $key . '.count'));
        } finally {
            @chmod($dir, 0700);
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 4) — controller probe reproduction: a stored
     * window that is FUTURE-relative (clock rollback) or MISALIGNED (not
     * epoch-aligned to window_seconds) must fail closed without resetting or
     * deleting anything. Normal FORWARD window expiry must still work.
     */
    public function testFutureOrMisalignedStoredWindowsFailClosed(): void
    {
        try {
            // Clock rollback: first consume at T, second consume at an earlier
            // time so the stored window is future-relative. Client limit 1 and
            // global limit 1 are both exhausted; the rollback must not refresh
            // either budget.
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 1, 1, 10);
            $key = hash('sha256', 'rollback-client');
            $t1 = 1800000000; // epoch-aligned to 60s windows
            $this->assertTrue($store->consume($key, $t1)->allowed(), 'first consume must be allowed');
            $t2 = 1799999940; // earlier window: stored window becomes future-relative
            $second = $store->consume($key, $t2);
            $this->assertFalse($second->allowed(), 'a future-relative stored window must never refresh the budget');
            $this->assertTrue($second->capacityExceeded(), 'clock rollback must produce a closed 503/error decision');
            // Evidence preserved: neither counter was reset, rewritten or deleted.
            $this->assertSame(['window' => $t1, 'count' => 1], $this->readCounter($dir . '/client_' . $key . '.count'));
            $this->assertSame(['window' => $t1, 'count' => 1], $this->readCounter($dir . '/global.count'));

            // Normal FORWARD expiry still works: a later window frees budget.
            $this->assertTrue($store->consume($key, $t1 + 61)->allowed(), 'normal forward window expiry must still work');

            // Misaligned stored window (not a multiple of window_seconds) is
            // corruption: fail closed instead of expiring or resetting.
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 100, 1000, 10);
            $now = 1800000000;
            $key2 = hash('sha256', 'misaligned-client');
            $misaligned = $now - 1; // past, but not epoch-aligned to 60s
            file_put_contents($dir2 . '/client_' . $key2 . '.count', (string)json_encode(['window' => $misaligned, 'count' => 5]));
            file_put_contents($dir2 . '/global.count', (string)json_encode(['window' => $misaligned, 'count' => 5]));
            $decision = $store2->consume($key2, $now);
            $this->assertFalse($decision->allowed(), 'misaligned stored windows must fail closed');
            $this->assertTrue($decision->capacityExceeded(), 'misaligned windows must produce a closed 503/error decision');
            $this->assertSame(['window' => $misaligned, 'count' => 5], $this->readCounter($dir2 . '/client_' . $key2 . '.count'), 'misaligned client counter must not be modified or deleted');
            $this->assertSame(['window' => $misaligned, 'count' => 5], $this->readCounter($dir2 . '/global.count'), 'misaligned global counter must not be reset');

            // Isolated GLOBAL check: future-relative global window with a
            // well-formed CURRENT client bucket — only the global window check
            // can catch this (the client enumeration sees nothing wrong).
            $dir3 = $this->tempDir();
            $store3 = new WorkloadCounterStore($dir3, 60, 100, 1000, 10);
            $key3 = hash('sha256', 'global-rollback-client');
            $this->assertTrue($store3->consume($key3, $t1)->allowed(), 'setup consume must be allowed');
            file_put_contents($dir3 . '/global.count', (string)json_encode(['window' => $t1 + 60, 'count' => 7]));
            $decision3 = $store3->consume($key3, $t1);
            $this->assertFalse($decision3->allowed(), 'a future-relative global window must fail closed on its own');
            $this->assertTrue($decision3->capacityExceeded(), 'future global window must produce a closed 503/error decision');
            $this->assertSame(['window' => $t1 + 60, 'count' => 7], $this->readCounter($dir3 . '/global.count'), 'future global counter must not be reset');

            // Isolated CLIENT check: future-relative client bucket with a
            // CURRENT global counter — only the enumeration window check can
            // catch this.
            $dir4 = $this->tempDir();
            $store4 = new WorkloadCounterStore($dir4, 60, 100, 1000, 10);
            $key4 = hash('sha256', 'client-rollback-client');
            $this->assertTrue($store4->consume($key4, $t1)->allowed(), 'setup consume must be allowed');
            file_put_contents($dir4 . '/client_' . $key4 . '.count', (string)json_encode(['window' => $t1 + 60, 'count' => 7]));
            $decision4 = $store4->consume($key4, $t1);
            $this->assertFalse($decision4->allowed(), 'a future-relative client bucket must fail closed on its own');
            $this->assertTrue($decision4->capacityExceeded(), 'future client window must produce a closed 503/error decision');
            $this->assertSame(['window' => $t1 + 60, 'count' => 7], $this->readCounter($dir4 . '/client_' . $key4 . '.count'), 'future client counter must not be deleted or rewritten');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 4) — enumeration must be bounded streaming work,
     * not unbounded materialization: every traversed non-dot entry is charged
     * against a hard total-work cap tied to maxClientBuckets
     * (maxClientBuckets * 4 + 16). Exceeding the cap fails closed; unexamined
     * entries are never treated as absent.
     */
    public function testStoreEnumerationWorkIsHardBounded(): void
    {
        try {
            $dir = $this->tempDir();
            // maxClientBuckets 4 → total-work cap = 4*4 + 16 = 32 entries.
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 4);
            $now = time();
            $key = hash('sha256', 'bound-client');
            // 40 foreign entries (never bucket files) plus the .lock created by
            // consume(): 41 traversed entries > 33, so the cap binds regardless
            // of directory iteration order.
            for ($i = 0; $i < 40; $i++) {
                file_put_contents($dir . '/foreign_' . str_pad((string)$i, 3, '0', STR_PAD_LEFT), 'x');
            }
            $decision = $store->consume($key, $now);
            $this->assertFalse($decision->allowed(), 'exceeding the total-work bound must fail closed');
            $this->assertTrue($decision->capacityExceeded(), 'bound exceeded must produce a closed 503/error decision');
            // No budget was created and nothing was modified.
            $this->assertSame([], glob($dir . '/client_*.count') ?: [], 'no client budget may be created when the bound binds');
            $this->assertFalse(is_file($dir . '/global.count'), 'no global budget may be created when the bound binds');
            $this->assertSame(40, count(glob($dir . '/foreign_*') ?: []), 'foreign entries must never be touched');

            // Control: within the bound, the same store operates normally.
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 100, 1000, 4);
            for ($i = 0; $i < 10; $i++) {
                file_put_contents($dir2 . '/foreign_' . str_pad((string)$i, 3, '0', STR_PAD_LEFT), 'x');
            }
            $this->assertTrue($store2->consume($key, $now)->allowed(), 'within the work bound the store must operate normally');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 4) — adverse filesystem paths must never create
     * a fresh budget: (a) a failed expired-bucket unlink must fail closed
     * instead of being ignored (capacity bypass / silent stale accumulation);
     * (b) a bucket entry listed at enumeration but not readable as a counter
     * file at read time (dangling symlink) must fail closed instead of being
     * treated as absent.
     */
    public function testStoreAdverseReadAndDeletePathsFailClosed(): void
    {
        try {
            // (a) Failed expired-bucket deletion: store locked to read/execute
            // (0500) after .lock/global/client files exist — reads and locks
            // still work, unlink() fails.
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 1);
            $now = time();
            $windowStart = intdiv($now, 60) * 60;
            $keyA = hash('sha256', 'unlink-client');
            $this->assertTrue($store->consume($keyA, $now)->allowed(), 'setup consume must be allowed');
            // Age the client bucket into an earlier epoch-aligned window.
            $oldWindow = $windowStart - 60;
            $clientFile = $dir . '/client_' . $keyA . '.count';
            file_put_contents($clientFile, (string)json_encode(['window' => $oldWindow, 'count' => 3]));
            clearstatcache();

            chmod($dir, 0500);
            clearstatcache();
            try {
                $decision = $store->consume($keyA, $now);
                $this->assertFalse($decision->allowed(), 'failed expired-bucket deletion must not permit a capacity bypass');
                $this->assertTrue($decision->capacityExceeded(), 'failed deletion must produce a closed 503/error decision, not silent stale accumulation');
                $this->assertSame(['window' => $oldWindow, 'count' => 3], $this->readCounter($clientFile), 'the expired bucket must not be silently overwritten or dropped');
            } finally {
                chmod($dir, 0700);
                clearstatcache();
            }
            // Recovery: once deletion succeeds, normal forward expiry works.
            $this->assertTrue($store->consume($keyA, $now)->allowed(), 'normal forward expiry must work once deletion succeeds');
            $this->assertSame(['window' => $windowStart, 'count' => 1], $this->readCounter($clientFile));

            // (b) Listed-but-unreadable bucket entry (dangling symlink with a
            // valid bucket name): fail closed, never treat as absent.
            $dir2 = $this->tempDir();
            $store2 = new WorkloadCounterStore($dir2, 60, 100, 1000, 10);
            $key2 = hash('sha256', 'symlink-client');
            symlink($dir2 . '/nonexistent-target', $dir2 . '/client_' . $key2 . '.count');
            $decision2 = $store2->consume($key2, $now);
            $this->assertFalse($decision2->allowed(), 'a listed but unreadable bucket entry must fail closed');
            $this->assertTrue($decision2->capacityExceeded(), 'read failure must produce a closed 503/error decision');
            $this->assertFalse(is_file($dir2 . '/global.count'), 'no global budget may be created from a read failure');
        } finally {
            @chmod($dir, 0700);
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 3 (re-review Minor 3): the enumeration work-cap calculation
     * (maxClientBuckets * 4 + 16) must be checked against integer overflow —
     * an extreme accepted configuration must be refused at construction
     * instead of overflowing to float and destroying the integer bound.
     * Boundary tests: the largest safe value is accepted, one more is refused.
     */
    public function testWorkCapArithmeticIsCheckedAgainstOverflow(): void
    {
        try {
            $dir = $this->tempDir();
            $maxSafe = intdiv(PHP_INT_MAX - 16, 4);
            $store = new WorkloadCounterStore($dir, 60, 1, 1, $maxSafe);
            $this->assertTrue($store instanceof WorkloadCounterStore, 'the largest non-overflowing max_client_buckets must be accepted');
            // The cap computation stays an exact integer at the boundary.
            $this->assertTrue($store->consume(str_repeat('a', 64), time())->allowed());

            $this->assertThrows(
                static fn() => new WorkloadCounterStore($dir, 60, 1, 1, $maxSafe + 1),
                \InvalidArgumentException::class,
                'a max_client_buckets value that would overflow the work-cap multiplication must be refused'
            );
            $this->assertThrows(
                static fn() => new WorkloadCounterStore($dir, 60, 1, 1, PHP_INT_MAX),
                \InvalidArgumentException::class,
                'PHP_INT_MAX max_client_buckets must be refused'
            );
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCounterFilesAreWrittenWithOwnerOnlyModes(): void
    {
        try {
            $dir = $this->tempDir();
            $store = new WorkloadCounterStore($dir, 60, 100, 1000, 10);
            $this->assertTrue($store->consume(str_repeat('b', 64), time())->allowed());

            foreach (glob($dir . '/*.count') ?: [] as $file) {
                $this->assertSame(0600, fileperms($file) & 0777, 'counter files must be owner-only: ' . basename($file));
            }
            $this->assertSame(0600, fileperms($dir . '/.lock') & 0777, 'the lock file must be owner-only');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Important 1/6, ADR-0011) — matched-route metadata drives
     * fail-closed descriptor validation, separate from every-request counter
     * admission. Calculation routes MUST present their required work
     * descriptor (missing → 422); safe methods are NOT automatically exempt;
     * non-calculation routes skip validation entirely. Unknown routes never
     * reach validation at all (routing 404/405 first — pipeline tests).
     */
    public function testMatchedRouteMetadataDrivesFailClosedValidation(): void
    {
        try {
            $dir = $this->tempDir();
            $validator = new WorkloadDescriptorValidator($this->config($this->http(), $this->workload($dir)));
            $calcRoute = RouteWorkload::calculation($this->bodyScenariosExtractor());
            $nonCalcRoute = RouteWorkload::nonCalculation();

            $expectRejected = function (string $method, string $path, array $body, string $code) use ($validator, $calcRoute): void {
                $response = $validator->validate($this->request($method, $path, $body, ''), $calcRoute);
                $this->assertErrorResponse($response, 422, $code);
            };

            // Calculation route missing its required descriptor → fail closed.
            $expectRejected('POST', '/calculate', [], 'workload.invalid_calculation');
            // Only the CSRF field: still no work descriptor → fail closed.
            $expectRejected('POST', '/calculate', ['_csrf' => 'sometoken'], 'workload.invalid_calculation');
            // Body with no recognized keys (the old pass-through hole).
            $expectRejected('POST', '/calculate', ['unrelated' => 'value'], 'workload.invalid_calculation');
            // Nested calculation-shaped input: no top-level descriptor.
            $expectRejected('POST', '/calculate', ['data' => ['scenarios' => [['term_months' => 12]]]], 'workload.invalid_calculation');
            // Empty descriptor list on a calculation route → fail closed.
            $expectRejected('POST', '/calculate', ['scenarios' => []], 'workload.invalid_calculation');
            // Unknown key INSIDE a work descriptor.
            $expectRejected('POST', '/calculate', ['scenarios' => [['term_months' => 12, 'unexpected' => 1]]], 'workload.invalid_calculation');
            // Unwrapped top-level descriptor keys: the extractor finds no
            // descriptor list → fail closed.
            $expectRejected('POST', '/calculate', ['term_months' => 12], 'workload.invalid_calculation');

            // A present, in-bounds descriptor validates (null = allowed).
            $this->assertNull($validator->validate(
                $this->request('POST', '/calculate', ['scenarios' => [['term_months' => 12]], '_csrf' => 'sometoken'], ''),
                $calcRoute
            ));

            // Safe methods are NOT automatically exempt: a GET on a
            // calculation-declared route with no descriptor fails closed too
            // (Task 8 session-resident GET simulations can be bounded).
            $expectRejected('GET', '/calculate', [], 'workload.invalid_calculation');
            $expectRejected('GET', '/calculate', ['scenarios' => [['term_months' => 99999]]], 'workload.term_out_of_range');

            // Non-calculation routes skip validation entirely, any method/body.
            $this->assertNull($validator->validate($this->request('POST', '/logout', ['anything' => 'goes', 'nested' => ['x' => 1]], ''), $nonCalcRoute));
            $this->assertNull($validator->validate($this->request('GET', '/', ['scenarios' => [['term_months' => 99999]]], ''), $nonCalcRoute));

            // Fix round 3 (Risk B): UNCLASSIFIED metadata (omitted at route
            // registration) is rejected on EVERY method before the controller
            // — omitted metadata must never silently disable work validation.
            $unclassifiedRoute = RouteWorkload::unclassified();
            $this->assertErrorResponse(
                $validator->validate($this->request('GET', '/future', [], ''), $unclassifiedRoute),
                422,
                'workload.unclassified_route'
            );
            $this->assertErrorResponse(
                $validator->validate($this->request('POST', '/future', ['scenarios' => [['term_months' => 12]]], ''), $unclassifiedRoute),
                422,
                'workload.unclassified_route'
            );
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * Fix round 2 (Minor 4 + Important 8): the translator is an optional
     * constructor dependency (the reserved '_translator' config key is
     * removed), for both every-request admission (WorkloadLimitMiddleware)
     * and descriptor validation (WorkloadDescriptorValidator).
     */
    public function testRejectionsCarryLocalizedMessagesWhenATranslatorIsWired(): void
    {
        try {
            $dir = $this->tempDir();
            $root = dirname(__DIR__, 3);
            $translator = new \OpenWealth\Infrastructure\I18n\Translator('de-DE', $root . '/translations');
            $config = $this->config($this->http(), $this->workload($dir));

            // Admission (429) via the optional third constructor argument.
            $store = new WorkloadCounterStore($dir, 60, 1, 1000, 10);
            $middleware = new WorkloadLimitMiddleware($config, $store, $translator);
            $engineCalls = 0;
            $next = $this->spy($engineCalls);
            $this->assertSame(200, $middleware->handle($this->request('GET', '/', [], '', '203.0.113.7'), $next)->status());
            $response = $middleware->handle($this->request('GET', '/', [], '', '203.0.113.7'), $next);
            $this->assertSame(429, $response->status());
            $decoded = json_decode($response->body(), true);
            $this->assertSame('workload.rate_exceeded', $decoded['error']['code'] ?? null, 'the technical code must stay stable');
            $this->assertSame($translator->trans('workload.rate_exceeded'), $decoded['error']['message'] ?? null, 'the localized message must come from the external dictionary');
            $this->assertTrue(isset($response->headers()['Retry-After']));

            // Descriptor validation (422) via the validator's constructor.
            $validator = new WorkloadDescriptorValidator($config, $translator);
            $calcRoute = RouteWorkload::calculation($this->bodyScenariosExtractor());
            $response = $validator->validate($this->request('POST', '/calculate', [], ''), $calcRoute);
            $this->assertErrorResponse($response, 422, 'workload.invalid_calculation');
            $decoded = json_decode($response->body(), true);
            $this->assertSame($translator->trans('workload.invalid_calculation'), $decoded['error']['message'] ?? null);

            // Without a translator both stay code-only.
            $plainMiddleware = new WorkloadLimitMiddleware($config, new WorkloadCounterStore($dir, 60, 1, 1000, 10));
            $response = $plainMiddleware->handle($this->request('GET', '/', [], '', '203.0.113.8'), $next);
            $response = $plainMiddleware->handle($this->request('GET', '/', [], '', '203.0.113.8'), $next);
            $decoded = json_decode($response->body(), true);
            $this->assertSame(['error' => ['code' => 'workload.rate_exceeded']], $decoded, 'no translator must mean code-only');

            $plainValidator = new WorkloadDescriptorValidator($config);
            $response = $plainValidator->validate($this->request('POST', '/calculate', [], ''), $calcRoute);
            $decoded = json_decode($response->body(), true);
            $this->assertSame(['error' => ['code' => 'workload.invalid_calculation']], $decoded, 'no translator must mean code-only');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @param array<string, mixed> $http @param array<string, mixed> $workload @return array<string, mixed> */
    private function config(array $http, array $workload): array
    {
        return ['http' => $http, 'workload' => $workload];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function http(array $overrides = []): array
    {
        return array_merge(['max_body_bytes' => 65536, 'max_json_depth' => 32], $overrides);
    }

    /**
     * Test-only work-descriptor extractor: maps the request body's
     * 'scenarios' key to the descriptor list (null when absent). Task 1
     * ships NO production calculation route; Tasks 4/8 supply the canonical
     * extractor for every calculation method (ADR-0011).
     */
    private function bodyScenariosExtractor(): WorkDescriptorExtractor
    {
        return new class implements WorkDescriptorExtractor {
            public function extract(Request $request): ?array
            {
                $scenarios = $request->body()['scenarios'] ?? null;
                return is_array($scenarios) ? $scenarios : null;
            }
        };
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function workload(string $storagePath, array $overrides = []): array
    {
        return array_merge([
            'max_abs_rate' => 100.0,
            'max_term_months' => 600,
            'max_event_items' => 1000,
            'max_scenarios' => 20,
            'max_total_units' => 1000000,
            'window_seconds' => 60,
            'client_limit' => 100,
            'global_limit' => 1000,
            'max_client_buckets' => 1000,
            'storage_path' => $storagePath,
            'trusted_proxies' => [],
            // Contract-format test key (64 lowercase hex from the CSPRNG
            // generator): the middleware enforces the encoding contract since
            // fix round 2 (Important 7 / ADR-0012). Format validation only.
            'client_hash_key' => bin2hex(random_bytes(32)),
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function appConfig(): array
    {
        $path = dirname(__DIR__, 3) . '/config/app.php';
        if (!is_file($path)) {
            $this->fail('config/app.php is missing');
        }
        $config = require $path;
        $this->assertTrue(is_array($config), 'config/app.php must return an array');
        return $config;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function request(string $method, string $uri, array $body = [], string $rawBody = '', string $remoteAddr = '203.0.113.7', array $headers = []): Request
    {
        $server = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'REMOTE_ADDR' => $remoteAddr];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        return Request::fromGlobals($server, [], $body, $rawBody);
    }

    private function spy(int &$calls): callable
    {
        return static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, ['Content-Type' => 'text/plain'], 'engine-ok');
        };
    }

    private function assertErrorResponse(Response $response, int $status, string $code): void
    {
        $this->assertSame($status, $response->status(), 'unexpected status; body: ' . $response->body());
        $decoded = json_decode($response->body(), true);
        $this->assertTrue(is_array($decoded), 'error body must be JSON: ' . $response->body());
        $this->assertSame($code, $decoded['error']['code'] ?? null, 'unexpected error code; body: ' . $response->body());
    }

    /** Builds an array nested exactly $levels deep (the outermost array counts as depth 1). */
    private function nested(int $levels): array
    {
        $body = [];
        $cursor = &$body;
        for ($i = 1; $i < $levels; $i++) {
            $cursor['n'] = [];
            $cursor = &$cursor['n'];
        }
        unset($cursor);
        return $body;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/ow_work_' . bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function cleanupTempDirs(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
    }

    /** @return array<string, int> */
    private function readCounter(string $file): array
    {
        $data = json_decode((string)file_get_contents($file), true);
        $this->assertTrue(is_array($data) && isset($data['window'], $data['count']), 'counter file must be readable JSON: ' . basename($file));
        return $data;
    }

    /** @return array<string, mixed> */
    private function workloadJob(string $dir, int $window, int $clientLimit, int $globalLimit, int $maxBuckets, string $clientKey, int $now, int $consumes): array
    {
        return [
            'storage_path' => $dir,
            'window_seconds' => $window,
            'client_limit' => $clientLimit,
            'global_limit' => $globalLimit,
            'max_client_buckets' => $maxBuckets,
            'client_key' => $clientKey,
            'now' => $now,
            'consumes' => $consumes,
            'sleep_micros' => 2000,
        ];
    }

    /**
     * @param list<array<string, mixed>> $jobs
     * @return list<array<string, mixed>>
     */
    private function runParallel(array $jobs): array
    {
        $running = [];
        foreach ($jobs as $job) {
            $jobFile = tempnam(sys_get_temp_dir(), 'ow_wjob_');
            if ($jobFile === false) {
                $this->fail('could not create workload job file');
            }
            file_put_contents($jobFile, (string)json_encode($job));
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/Fixtures/workload_harness.php', $jobFile, dirname(__DIR__, 3)],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            if (!is_resource($process)) {
                @unlink($jobFile);
                $this->fail('could not start workload harness process');
            }
            $running[] = ['process' => $process, 'pipes' => $pipes, 'jobFile' => $jobFile];
        }
        $results = [];
        foreach ($running as $entry) {
            fclose($entry['pipes'][0]);
            $stdout = (string)stream_get_contents($entry['pipes'][1]);
            $stderr = (string)stream_get_contents($entry['pipes'][2]);
            fclose($entry['pipes'][1]);
            fclose($entry['pipes'][2]);
            $exit = proc_close($entry['process']);
            @unlink($entry['jobFile']);
            $out = json_decode($stdout, true);
            if (!is_array($out) || $exit !== 0) {
                $this->fail("workload harness failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
            }
            // Fix round 2, Minor 7: successful subprocess runs must not emit
            // warnings — stderr is required empty so the zero-warning claim
            // is continuously evidenced, not assumed.
            $this->assertSame('', trim($stderr), 'successful workload harness run must not emit warnings/notices on stderr');
            $results[] = $out;
        }
        return $results;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
