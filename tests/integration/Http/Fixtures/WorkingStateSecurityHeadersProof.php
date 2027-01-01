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
 *   - Content-Security-Policy must be a simple single policy: ANY comma is
 *     rejected fail-closed before parsing (no multi-policy semantics are
 *     inferred);
 *   - it must contain EXACTLY ONE frame-ancestors directive, counted by
 *     exact directive name CASE-INSENSITIVELY (CSP3 names are
 *     case-insensitive) followed by whitespace or end — lookalikes such as
 *     frame-ancestorsx or xframe-ancestors never match — and that single
 *     original trimmed directive must equal the exact lowercase literal
 *     "frame-ancestors 'none'" (case-sensitive value comparison). Duplicates
 *     are rejected in either order and any casing (CSP3 first-directive-wins
 *     would honor an unsafe first occurrence); other unrelated configured
 *     directives may surround it;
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
     * Single-policy CSP with exactly one frame-ancestors directive whose
     * original trimmed value is exactly the lowercase literal
     * "frame-ancestors 'none'".
     *
     * - Any comma rejects fail-closed before parsing: only a simple
     *   single-policy CSP is accepted, no multi-policy semantics are
     *   inferred (controller round-2 ruling).
     * - Directive names are counted CASE-INSENSITIVELY (CSP3 names are
     *   case-insensitive and first occurrence wins), still requiring the
     *   name to be followed by whitespace or end so lookalikes such as
     *   frame-ancestorsx or xframe-ancestors never match.
     * - Exactly one matching directive is required (duplicates rejected in
     *   either order and any casing), and its original trimmed value must
     *   equal the exact lowercase literal via a case-sensitive comparison.
     */
    private static function cspEnforcesFrameAncestorsNone(mixed $csp): bool
    {
        if (!is_string($csp) || str_contains($csp, ',')) {
            return false;
        }
        $frameAncestorsDirectives = [];
        foreach (explode(';', $csp) as $directive) {
            $directive = trim($directive);
            if (preg_match('/^frame-ancestors(?=\s|$)/i', $directive) === 1) {
                $frameAncestorsDirectives[] = $directive;
            }
        }
        return count($frameAncestorsDirectives) === 1
            && $frameAncestorsDirectives[0] === self::CSP_FRAME_ANCESTORS_DIRECTIVE;
    }
}
