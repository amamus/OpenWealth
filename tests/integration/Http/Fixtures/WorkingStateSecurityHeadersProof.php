<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http\Fixtures;

use OpenWealth\Http\Response;

/**
 * Test-only proof predicate for the redacted working-state harness
 * (slice 3A review round 1, finding F-1 fix). Computes the fixed boolean
 * securityHeadersPresent from the ACTUAL response with EXACT mandatory
 * values — never loose substring or mere-presence checks:
 *
 *   - Content-Security-Policy must contain the exact directive
 *     "frame-ancestors 'none'" (other configured directives may surround
 *     it; lookalike directive names or a weakened directive do not count);
 *   - Referrer-Policy exactly "no-referrer";
 *   - X-Content-Type-Options exactly "nosniff";
 *   - X-Frame-Options exactly "DENY";
 *   - Cache-Control exactly "no-store" (not a substring);
 *   - on secure requests Strict-Transport-Security exactly
 *     "max-age=31536000"; on insecure requests HSTS is not required.
 *
 * The expected values are fixed literals on purpose: this proof must
 * independently verify the mandatory contract rather than mirror
 * configurable production defaults. The real harness calls present() with
 * the actual kernel response; direct tests exercise it with real Response
 * objects for values configuration alone cannot alter (Cache-Control, HSTS).
 * Returns a fixed boolean only — no header values ever cross the redacted
 * boundary.
 */
final class WorkingStateSecurityHeadersProof
{
    public const CSP_FRAME_ANCESTORS_DIRECTIVE = "frame-ancestors 'none'";
    public const REFERRER_POLICY = 'no-referrer';
    public const CONTENT_TYPE_OPTIONS = 'nosniff';
    public const FRAME_OPTIONS = 'DENY';
    public const CACHE_CONTROL = 'no-store';
    public const STRICT_TRANSPORT_SECURITY = 'max-age=31536000';

    public static function present(Response $response, bool $secure): bool
    {
        $headers = $response->headers();
        $csp = $headers['Content-Security-Policy'] ?? null;
        $directives = is_string($csp) ? array_map('trim', explode(';', $csp)) : [];
        return in_array(self::CSP_FRAME_ANCESTORS_DIRECTIVE, $directives, true)
            && ($headers['Referrer-Policy'] ?? null) === self::REFERRER_POLICY
            && ($headers['X-Content-Type-Options'] ?? null) === self::CONTENT_TYPE_OPTIONS
            && ($headers['X-Frame-Options'] ?? null) === self::FRAME_OPTIONS
            && ($headers['Cache-Control'] ?? null) === self::CACHE_CONTROL
            && (!$secure || ($headers['Strict-Transport-Security'] ?? null) === self::STRICT_TRANSPORT_SECURITY);
    }
}
