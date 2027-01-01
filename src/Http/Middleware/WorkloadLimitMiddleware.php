<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\Security\WorkloadCounterStore;

/**
 * Workload admission control (M2 Task 1; prompt §60/§61).
 *
 * Two responsibilities, both completed before any engine callable:
 *
 * 1. Calculation bounds (422): amounts stay inside the MonetaryMath cent
 *    envelope, rates are finite and within the configured absolute ceiling,
 *    dates are valid ISO calendar dates, terms and item counts are integers
 *    within the configured bounds, scenario count is bounded, and the total
 *    scenario x month x item work is computed with checked integer
 *    arithmetic before any allocation. Bodies without workload keys are not
 *    calculation requests and pass through (schema validation belongs to the
 *    canonical input model, Task 4).
 *
 * 2. Shared atomic counters (429/503): the client identifier is a keyed
 *    HMAC-SHA-256 digest of the client address — raw IPs are never stored.
 *    Forwarded headers are ignored unless the immediate peer is an
 *    explicitly configured trusted proxy (default: none).
 *
 * Bounds are validated before counters are consumed, so malformed input
 * never burns rate budget; both run before the next callable, which is the
 * application/engine boundary.
 */
final class WorkloadLimitMiddleware
{
    private const WORKLOAD_KEYS = ['scenarios', 'term_months', 'annual_rate', 'amounts', 'dates', 'items', 'events'];
    private const DESCRIPTOR_KEYS = ['term_months', 'annual_rate', 'amounts', 'dates', 'items', 'events'];

    private readonly float $maxAbsRate;
    private readonly int $maxTermMonths;
    private readonly int $maxEventItems;
    private readonly int $maxScenarios;
    private readonly int $maxTotalUnits;
    private readonly string $clientHashKey;
    /** @var list<string> */
    private readonly array $trustedProxies;

    /** @param array<string, mixed> $config full application config (uses the 'workload' section) */
    public function __construct(array $config, private readonly WorkloadCounterStore $store)
    {
        $workload = $config['workload'] ?? [];
        if (!is_array($workload)) {
            throw new \InvalidArgumentException('workload config section must be an array');
        }
        $maxAbsRate = $workload['max_abs_rate'] ?? 100.0;
        if ((!is_int($maxAbsRate) && !is_float($maxAbsRate)) || !is_finite((float)$maxAbsRate) || (float)$maxAbsRate <= 0.0) {
            throw new \InvalidArgumentException('workload.max_abs_rate must be a positive finite number');
        }
        $this->maxAbsRate = (float)$maxAbsRate;
        $this->maxTermMonths = self::positiveInt($workload['max_term_months'] ?? 600, 'workload.max_term_months');
        $this->maxEventItems = self::positiveInt($workload['max_event_items'] ?? 1000, 'workload.max_event_items');
        $this->maxScenarios = self::positiveInt($workload['max_scenarios'] ?? 20, 'workload.max_scenarios');
        $this->maxTotalUnits = self::positiveInt($workload['max_total_units'] ?? 1000000, 'workload.max_total_units');

        // Keyed pseudonymity requires a high-entropy secret: short keys
        // (including the previously committed public development key) are
        // refused (review round 1, Important 3). Resolution and the
        // production fail-closed rule live in the bootstrap
        // (resolveWorkloadHashKey); this constructor enforces the floor.
        $hashKey = $workload['client_hash_key'] ?? '';
        if (!is_string($hashKey) || strlen($hashKey) < 32) {
            throw new \InvalidArgumentException('workload.client_hash_key must be a high-entropy string of at least 32 characters');
        }
        $this->clientHashKey = $hashKey;

        $trusted = $workload['trusted_proxies'] ?? [];
        if (!is_array($trusted)) {
            throw new \InvalidArgumentException('workload.trusted_proxies must be an array');
        }
        foreach ($trusted as $proxy) {
            if (!is_string($proxy) || $proxy === '') {
                throw new \InvalidArgumentException('workload.trusted_proxies must contain non-empty strings');
            }
        }
        $this->trustedProxies = array_values($trusted);
    }

    public function handle(Request $request, callable $next): Response
    {
        $violation = $this->validateWorkload($request->body());
        if ($violation !== null) {
            return ErrorResponse::withCode(422, $violation);
        }

        $clientKey = hash_hmac('sha256', $this->clientAddress($request), $this->clientHashKey);
        $decision = $this->store->consume($clientKey, time());
        if ($decision->capacityExceeded()) {
            return ErrorResponse::withCode(503, 'workload.capacity_exceeded');
        }
        if (!$decision->allowed()) {
            return ErrorResponse::withCode(429, 'workload.rate_exceeded', [
                'Retry-After' => (string)max(1, $decision->retryAfterSeconds()),
            ]);
        }
        return $next($request);
    }

    /**
     * The client address: the immediate peer, unless that peer is an
     * explicitly configured trusted proxy, in which case the rightmost
     * untrusted X-Forwarded-For entry is used. Forwarded headers from
     * anywhere else are ignored entirely (default configuration).
     */
    private function clientAddress(Request $request): string
    {
        $remote = $request->remoteAddr() ?? '';
        if ($remote === '' || $this->trustedProxies === [] || !in_array($remote, $this->trustedProxies, true)) {
            return $remote;
        }
        $forwarded = $request->header('X-Forwarded-For');
        if ($forwarded === null || trim($forwarded) === '') {
            return $remote;
        }
        $entries = array_values(array_filter(array_map('trim', explode(',', $forwarded)), static fn(string $e): bool => $e !== ''));
        for ($i = count($entries) - 1; $i >= 0; $i--) {
            if (!in_array($entries[$i], $this->trustedProxies, true)) {
                return $entries[$i];
            }
        }
        // The whole chain is trusted: the leftmost entry is the original client.
        return $entries[0] ?? $remote;
    }

    /**
     * @param array<string, mixed> $body
     * @return string|null technical error code, or null when within bounds
     */
    private function validateWorkload(array $body): ?string
    {
        $hasWorkloadKeys = false;
        foreach (self::WORKLOAD_KEYS as $key) {
            if (array_key_exists($key, $body)) {
                $hasWorkloadKeys = true;
                break;
            }
        }
        if (!$hasWorkloadKeys) {
            return null;
        }

        $descriptors = [];
        if (array_key_exists('scenarios', $body)) {
            if (!is_array($body['scenarios'])) {
                return 'workload.invalid_calculation';
            }
            if (count($body['scenarios']) > $this->maxScenarios) {
                return 'workload.too_many_scenarios';
            }
            foreach ($body['scenarios'] as $scenario) {
                if (!is_array($scenario)) {
                    return 'workload.invalid_calculation';
                }
                $descriptors[] = $scenario;
            }
        }
        $topLevel = array_intersect(self::DESCRIPTOR_KEYS, array_keys($body));
        if ($topLevel !== []) {
            $descriptors[] = $body;
        }

        $totalWork = 0;
        foreach ($descriptors as $descriptor) {
            $violation = $this->validateDescriptor($descriptor, $totalWork);
            if ($violation !== null) {
                return $violation;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $descriptor
     * @param int $totalWork accumulated work of previous descriptors (by reference semantics via return)
     */
    private function validateDescriptor(array $descriptor, int &$totalWork): ?string
    {
        $term = null;
        if (array_key_exists('term_months', $descriptor)) {
            $term = $descriptor['term_months'];
            if (!is_int($term) || $term < 1 || $term > $this->maxTermMonths) {
                return 'workload.term_out_of_range';
            }
        }

        if (array_key_exists('annual_rate', $descriptor)) {
            $rate = $descriptor['annual_rate'];
            if ((!is_int($rate) && !is_float($rate)) || !is_finite((float)$rate) || abs((float)$rate) > $this->maxAbsRate) {
                return 'workload.rate_out_of_range';
            }
        }

        if (array_key_exists('amounts', $descriptor)) {
            if (!is_array($descriptor['amounts'])) {
                return 'workload.invalid_calculation';
            }
            foreach ($descriptor['amounts'] as $amount) {
                if (!is_int($amount)) {
                    return 'workload.amount_out_of_range';
                }
                try {
                    MonetaryMath::validate($amount);
                } catch (\InvalidArgumentException) {
                    return 'workload.amount_out_of_range';
                }
            }
        }

        if (array_key_exists('dates', $descriptor)) {
            if (!is_array($descriptor['dates'])) {
                return 'workload.invalid_calculation';
            }
            foreach ($descriptor['dates'] as $date) {
                if (!$this->isValidIsoDate($date)) {
                    return 'workload.invalid_date';
                }
            }
        }

        $itemCount = 0;
        foreach (['items', 'events'] as $key) {
            if (array_key_exists($key, $descriptor)) {
                if (!is_array($descriptor[$key])) {
                    return 'workload.invalid_calculation';
                }
                $itemCount += count($descriptor[$key]);
            }
        }
        if ($itemCount > $this->maxEventItems) {
            return 'workload.too_many_items';
        }

        // Checked work arithmetic. Factors are range-checked above; the
        // guards below make overflow structurally impossible even if the
        // factor checks are ever relaxed. An absent term counts
        // conservatively as the configured maximum horizon.
        $effectiveTerm = $term ?? $this->maxTermMonths;
        if ($effectiveTerm > 0 && $itemCount > intdiv(PHP_INT_MAX, $effectiveTerm)) {
            return 'workload.work_exceeded';
        }
        $work = $effectiveTerm * $itemCount;
        if ($work > $this->maxTotalUnits - $totalWork) {
            return 'workload.work_exceeded';
        }
        $totalWork += $work;
        return null;
    }

    private function isValidIsoDate(mixed $date): bool
    {
        if (!is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return false;
        }
        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]);
    }

    private static function positiveInt(mixed $value, string $key): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("{$key} must be a positive integer");
        }
        return $value;
    }
}
