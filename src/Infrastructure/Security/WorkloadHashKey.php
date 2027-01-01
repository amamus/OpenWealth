<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Security;

/**
 * Workload HMAC key encoding contract (M2 Task 1, fix round 2,
 * Important 7 / ADR-0012) — single source of truth for the key format,
 * the labeled development key, the refused known-public keys and the
 * CSPRNG generator.
 *
 * CONTRACT RULING (standing owner instruction: "do not ask again, go
 * allways with your recommanded option"): outside explicit development a
 * key MUST be exactly 64 lowercase hex characters — the encoding of 32
 * bytes generated with random_bytes(32). Operators MUST generate keys
 * with the CSPRNG generator (bin/generate-workload-key or generate()).
 *
 * HONESTY RULE: isProductionFormat() is FORMAT/LENGTH validation only.
 * Entropy CANNOT be proven from the encoded string — formatting alone
 * does not prove entropy for every possible string (a 64-character
 * repeated string satisfies the format). The entropy guarantee comes from
 * the CSPRNG generation procedure, which is why the generator is provided
 * and mandated. Nothing here may be described as "verified entropy".
 */
final class WorkloadHashKey
{
    /** Strict production encoding: 32 bytes as 64 lowercase hex characters. */
    public const PATTERN = '/^[0-9a-f]{64}$/';

    /**
     * Clearly labeled non-production key, selectable ONLY by an explicit
     * development configuration (app.environment = 'development').
     */
    public const DEVELOPMENT_KEY = 'DEV-ONLY-NOT-FOR-PRODUCTION-openwealth-workload-hmac-key';

    /**
     * Known-public key material that must never be used in production, even
     * when explicitly configured: the labeled development key and the
     * previously committed public fallback key (review round 1, Important 3).
     *
     * @var list<string>
     */
    public const REFUSED_PUBLIC_KEYS = [
        self::DEVELOPMENT_KEY,
        'openwealth-dev-only-workload-hash-key',
    ];

    /**
     * Generate a production key with the CSPRNG: 32 bytes from
     * random_bytes(32), encoded as 64 lowercase hex characters. This is the
     * ONLY supported way to obtain a production key; format validation
     * alone cannot prove entropy (see the class docblock).
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Format/length validation ONLY (not entropy verification): exactly 64
     * lowercase hex characters.
     */
    public static function isProductionFormat(string $key): bool
    {
        return preg_match(self::PATTERN, $key) === 1;
    }

    /** Whether the key is the clearly labeled non-production development key. */
    public static function isLabeledDevelopmentKey(string $key): bool
    {
        return $key === self::DEVELOPMENT_KEY;
    }
}
