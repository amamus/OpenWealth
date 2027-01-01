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
 *   - Content-Security-Policy must contain EXACTLY ONE frame-ancestors
 *     directive (counted by exact directive name followed by whitespace or
 *     end — lookalikes such as frame-ancestorsx or xframe-ancestors never
 *     match) and that single trimmed directive must equal exactly
 *     "frame-ancestors 'none'". Duplicates are rejected in either order
 *     (CSP3 first-directive-wins would honor an unsafe first occurrence);
 *     other unrelated configured directives may surround it;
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
        return self::cspEnforcesFrameAncestorsNone($headers['Content-Security-Policy'] ?? null)
            && ($headers['Referrer-Policy'] ?? null) === self::REFERRER_POLICY
            && ($headers['X-Content-Type-Options'] ?? null) === self::CONTENT_TYPE_OPTIONS
            && ($headers['X-Frame-Options'] ?? null) === self::FRAME_OPTIONS
            && ($headers['Cache-Control'] ?? null) === self::CACHE_CONTROL
            && (!$secure || ($headers['Strict-Transport-Security'] ?? null) === self::STRICT_TRANSPORT_SECURITY);
    }

    /**
     * Exactly one frame-ancestors directive, counted by exact directive name
     * (the name must be followed by whitespace or end, so lookalikes such as
     * frame-ancestorsx or xframe-ancestors never match), whose trimmed value
     * is exactly "frame-ancestors 'none'". Duplicate directives are rejected
     * in either order: CSP3 first-directive-wins would honor an unsafe first
     * occurrence, so containment alone is not sufficient (review F-5).
     */
    private static function cspEnforcesFrameAncestorsNone(mixed $csp): bool
    {
        if (!is_string($csp)) {
            return false;
        }
        $frameAncestorsDirectives = [];
        foreach (explode(';', $csp) as $directive) {
            $directive = trim($directive);
            if (preg_match('/^frame-ancestors(?=\s|$)/', $directive) === 1) {
                $frameAncestorsDirectives[] = $directive;
            }
        }
        return count($frameAncestorsDirectives) === 1
            && $frameAncestorsDirectives[0] === self::CSP_FRAME_ANCESTORS_DIRECTIVE;
    }
}
