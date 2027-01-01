<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Security\WorkloadCounterStore;
use OpenWealth\Infrastructure\Security\WorkloadHashKey;

/**
 * Every-request counter admission (M2 Task 1; prompt §60/§61; fix round 2,
 * Important 1 — ADR-0011).
 *
 * EXACTLY ONE client/global counter consume per request, performed BEFORE
 * any rejection downstream: request limits (oversize/depth/malformed JSON),
 * the HTTPS redirect, routing 404/405, matched-route descriptor validation
 * and CSRF all run after this stage, so repeated early rejections eventually
 * produce 429 with Retry-After and capacity remains 503. No other pipeline
 * stage consumes counters (no double counting), and every early rejection
 * still makes zero controller/engine calls.
 *
 * Calculation work-bounds validation is deliberately NOT here: it lives in
 * WorkloadDescriptorValidator, driven by explicit matched-route metadata
 * inside the router's before-handler hook (ADR-0011).
 *
 * The client identifier is a keyed HMAC-SHA-256 digest of the client
 * address — raw IPs are never stored. Forwarded headers are ignored unless
 * the immediate peer is an explicitly configured trusted proxy (default:
 * none).
 */
final class WorkloadLimitMiddleware
{
    private readonly string $clientHashKey;
    /** @var list<string> */
    private readonly array $trustedProxies;

    /**
     * @param array<string, mixed> $config full application config (uses the 'workload' section)
     * @param Translator|null $translator optional; when wired, rejections
     *        carry the localized dictionary message alongside the stable code
     *        (fix round 1 Important 8; fix round 2 Minor 4 — optional
     *        constructor dependency instead of the removed '_translator'
     *        config key; existing two-argument construction remains valid)
     */
    public function __construct(
        array $config,
        private readonly WorkloadCounterStore $store,
        private readonly ?Translator $translator = null,
    ) {
        $workload = $config['workload'] ?? [];
        if (!is_array($workload)) {
            throw new \InvalidArgumentException('workload config section must be an array');
        }

        // Encoding contract (fix round 2, Important 7 / ADR-0012): the key
        // must be exactly 64 lowercase hex characters (32 bytes from
        // random_bytes(32)) or the clearly labeled non-production development
        // key. FORMAT/length validation only — entropy comes from the CSPRNG
        // generator (bin/generate-workload-key), never from this check;
        // formatting alone does not prove entropy for every possible string.
        // Resolution and the production fail-closed rule live in the
        // bootstrap (resolveWorkloadHashKey).
        $hashKey = $workload['client_hash_key'] ?? '';
        if (!is_string($hashKey) || (!WorkloadHashKey::isProductionFormat($hashKey) && !WorkloadHashKey::isLabeledDevelopmentKey($hashKey))) {
            throw new \InvalidArgumentException(
                'workload.client_hash_key must be exactly 64 lowercase hex characters (32 bytes from random_bytes(32); '
                . 'generate with bin/generate-workload-key) or the clearly labeled development key'
            );
        }
        // Fix round 3 (re-review Minor 2): DIRECT construction must not bypass
        // the composition resolver's guarantee — the labeled development key
        // is refused unless the config declares an explicit development
        // environment (absent app section defaults to production).
        if (WorkloadHashKey::isLabeledDevelopmentKey($hashKey)) {
            $app = $config['app'] ?? [];
            if (!is_array($app)) {
                throw new \InvalidArgumentException('app config section must be an array');
            }
            $environment = $app['environment'] ?? 'production';
            if (!is_string($environment) || $environment === '') {
                throw new \InvalidArgumentException('app.environment must be a non-empty string');
            }
            if ($environment !== 'development') {
                throw new \InvalidArgumentException(
                    'the labeled development key is refused outside an explicit development environment'
                );
            }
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
        $clientKey = hash_hmac('sha256', $this->clientAddress($request), $this->clientHashKey);
        $decision = $this->store->consume($clientKey, time());
        if ($decision->capacityExceeded()) {
            return ErrorResponse::localized(503, 'workload.capacity_exceeded', $this->translator);
        }
        if (!$decision->allowed()) {
            return ErrorResponse::localized(429, 'workload.rate_exceeded', $this->translator, [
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
}
