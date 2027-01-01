<?php
declare(strict_types=1);

/**
 * OpenWealth application configuration — M2 Task 1 baseline.
 *
 * All numeric limits below are technical abuse-prevention defaults (see the
 * M2 Task 1 controller addendum), not financial-policy advice. They can be
 * changed deliberately together with tests and documentation.
 *
 * Local overrides: create config/local.php (gitignored) returning an array
 * with the same structure; the bootstrap merges it over these defaults.
 * Secrets never belong in this file — use config/secrets.php (gitignored)
 * or environment variables.
 */

$projectRoot = dirname(__DIR__);

return [
    'app' => [
        // 'production' never discloses diagnostics; 'development' may.
        'environment' => 'production',
        // Task 1 uses a fixed default locale; Task 2 adds negotiation.
        'default_locale' => 'de-DE',
        // Used for HTTPS redirect targets; the Host header is never trusted.
        'canonical_host' => 'localhost',
    ],
    'session' => [
        // Private native-session files outside public/; fail closed if
        // missing, unsafe or unwritable. Create with restrictive permissions.
        'storage_path' => $projectRoot . '/storage/sessions',
        'idle_seconds' => 1800,
        'absolute_seconds' => 28800,
        'cleanup_batch' => 100,
        // Optional positive integer selecting the ONE end-to-end post-admission
        // operation budget C. Null derives 166 fixed online units + batch × 16,
        // including identity/maximum-rollback reserves (ADR-0014/0015). This is
        // not a separate validation/lock/cleanup/rollback budget.
        'operation_budget' => null,
        'cookie_secure' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
    ],
    'http' => [
        // Application-owned bound only; align the actual host post_max_size
        // using config/host/php.ini and docs/hosting-security.md.
        'max_body_bytes' => 65536,
        'max_json_depth' => 32,
    ],
    'workload' => [
        'max_abs_rate' => 100.0,
        'max_term_months' => 600,
        'max_event_items' => 1000,
        'max_scenarios' => 20,
        'max_total_units' => 1000000,
        'window_seconds' => 60,
        'client_limit' => 100,
        'global_limit' => 1000,
        'max_client_buckets' => 1000,
        // Atomic counter files outside public/; no raw IP addresses.
        'storage_path' => $projectRoot . '/storage/workload',
        // Default: none — X-Forwarded-For is always ignored. Only list
        // explicitly verified proxy infrastructure here.
        'trusted_proxies' => [],
        // Route classification is NOT configured here: fix round 2 (ADR-0011)
        // replaced path-based classification with explicit matched-route
        // metadata (RouteWorkload) declared at route registration.
        // HMAC key for workload client pseudonyms. Resolved fail-closed by
        // the bootstrap (resolveWorkloadHashKey): production REQUIRES an
        // override of exactly 64 lowercase hex characters (32 bytes from
        // random_bytes(32)) via this key, the OPENWEALTH_WORKLOAD_HASH_KEY
        // environment variable or config/secrets.php (gitignored). Generate
        // keys ONLY with the CSPRNG generator (php bin/generate-workload-key)
        // — format validation cannot prove entropy (ADR-0012). Only an
        // explicit development configuration (app.environment =
        // 'development') may fall back to the clearly labeled non-production
        // key. Null here means "not configured" — never a silent public
        // default.
        'client_hash_key' => null,
    ],
    'security' => [
        // HTTPS enforcement appropriate to the environment; override to
        // false only for local development over plain HTTP.
        'force_https' => true,
        'content_security_policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        'referrer_policy' => 'no-referrer',
    ],
];
