<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Http\Response;
use OpenWealth\Tests\Framework\TestCase;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateSecurityHeadersProof;

/**
 * Direct controls for the test-only security-headers proof predicate
 * (review F-1 fix). The real redacted harness calls the same predicate with
 * the actual kernel response; these tests exercise it with real Response
 * objects for values that configuration alone cannot alter (Cache-Control,
 * HSTS) and for lookalike/near-miss values of every previously loose
 * comparison. Every case asserts a fixed boolean; no header values cross any
 * redacted boundary.
 */
final class WorkingStateSecurityHeadersProofTest extends TestCase
{
    public function testExactMandatoryHeaderSetIsPresentOnSecureRequests(): void
    {
        $this->assertTrue($this->proof($this->mandatoryHeaders(), true));
    }

    public function testEmptyOrMissingHeadersNeverCountAsPresent(): void
    {
        $this->assertFalse($this->proof([], true));
        $this->assertFalse($this->proof([], false));
    }

    public function testCspRequiresTheExactFrameAncestorsNoneDirective(): void
    {
        $cases = [
            ['frame-ancestors *', "default-src 'self'; frame-ancestors *", false],
            ['no frame-ancestors directive', "default-src 'self'", false],
            ['only frame-ancestors *', "frame-ancestors *", false],
            ['lookalike directive name', "default-src 'self'; xframe-ancestors 'none'", false],
            ['lookalike name frame-ancestorsx', "default-src 'self'; frame-ancestorsx 'none'", false],
            ['bare directive name without value', "default-src 'self'; frame-ancestors", false],
            ['directive weakened with extra source', "default-src 'self'; frame-ancestors 'none' 'self'", false],
            ['exact directive among other directives', "default-src 'self'; frame-ancestors 'none'; img-src 'self'", true],
            ['exact directive without space after semicolon', "default-src 'self';frame-ancestors 'none'", true],
            ['empty CSP', '', false],
        ];
        foreach ($cases as [$label, $csp, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Content-Security-Policy'] = $csp;
            $this->assertSame($expected, $this->proof($headers, true), "CSP case: {$label}");
        }
        $headers = $this->mandatoryHeaders();
        unset($headers['Content-Security-Policy']);
        $this->assertFalse($this->proof($headers, true), 'CSP case: header missing');
    }

    public function testCspRejectsDuplicateFrameAncestorsUnsafeFirst(): void
    {
        // Review F-5: CSP3 first-directive-wins honors the unsafe first
        // occurrence, so any duplicate frame-ancestors directive must fail
        // even when one occurrence is the exact mandatory directive.
        $cases = [
            ['unsafe first then exact', "default-src 'self'; frame-ancestors *; frame-ancestors 'none'", false],
            ['multiple unsafe first then exact', "frame-ancestors *; frame-ancestors *; frame-ancestors 'none'", false],
            ['two unsafe duplicates', "frame-ancestors *; frame-ancestors *", false],
        ];
        foreach ($cases as [$label, $csp, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Content-Security-Policy'] = $csp;
            $this->assertSame($expected, $this->proof($headers, true), "CSP duplicate case: {$label}");
        }
    }

    public function testCspRejectsDuplicateFrameAncestorsSafeFirst(): void
    {
        // Duplicates are rejected in EITHER order, even when the first
        // occurrence is the exact mandatory directive.
        $cases = [
            ['exact first then unsafe', "default-src 'self'; frame-ancestors 'none'; frame-ancestors *", false],
            ['exact first then exact', "frame-ancestors 'none'; default-src 'self'; frame-ancestors 'none'", false],
        ];
        foreach ($cases as [$label, $csp, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Content-Security-Policy'] = $csp;
            $this->assertSame($expected, $this->proof($headers, true), "CSP duplicate case: {$label}");
        }
    }

    public function testCspRejectsRepeatedIdenticalFrameAncestorsDirectives(): void
    {
        $cases = [
            ['exact repeated twice', "default-src 'self'; frame-ancestors 'none'; frame-ancestors 'none'", false],
            ['exact repeated three times', "frame-ancestors 'none'; frame-ancestors 'none'; frame-ancestors 'none'", false],
        ];
        foreach ($cases as [$label, $csp, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Content-Security-Policy'] = $csp;
            $this->assertSame($expected, $this->proof($headers, true), "CSP duplicate case: {$label}");
        }
    }

    public function testReferrerPolicyMustBeExactlyNoReferrer(): void
    {
        $cases = [
            ['unsafe-url', 'unsafe-url', false],
            ['trailing space', 'no-referrer ', false],
            ['empty', '', false],
            ['exact', 'no-referrer', true],
        ];
        foreach ($cases as [$label, $value, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Referrer-Policy'] = $value;
            $this->assertSame($expected, $this->proof($headers, true), "Referrer-Policy case: {$label}");
        }
        $headers = $this->mandatoryHeaders();
        unset($headers['Referrer-Policy']);
        $this->assertFalse($this->proof($headers, true), 'Referrer-Policy case: header missing');
    }

    public function testCacheControlMustBeExactlyNoStore(): void
    {
        $cases = [
            ['public, no-store', 'public, no-store', false],
            ['no-store, max-age=0', 'no-store, max-age=0', false],
            ['no-cache', 'no-cache', false],
            ['trailing space', 'no-store ', false],
            ['empty', '', false],
            ['exact', 'no-store', true],
        ];
        foreach ($cases as [$label, $value, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Cache-Control'] = $value;
            $this->assertSame($expected, $this->proof($headers, true), "Cache-Control case: {$label}");
        }
        $headers = $this->mandatoryHeaders();
        unset($headers['Cache-Control']);
        $this->assertFalse($this->proof($headers, true), 'Cache-Control case: header missing');
    }

    public function testStrictTransportSecurityMustBeExactOnSecureRequests(): void
    {
        $cases = [
            ['max-age=0', 'max-age=0', false],
            ['wrong max-age', 'max-age=99999', false],
            ['exact value plus extra directive', 'max-age=31536000; includeSubDomains', false],
            ['trailing space', 'max-age=31536000 ', false],
            ['empty', '', false],
            ['exact', 'max-age=31536000', true],
        ];
        foreach ($cases as [$label, $value, $expected]) {
            $headers = $this->mandatoryHeaders();
            $headers['Strict-Transport-Security'] = $value;
            $this->assertSame($expected, $this->proof($headers, true), "HSTS secure case: {$label}");
        }
        $headers = $this->mandatoryHeaders();
        unset($headers['Strict-Transport-Security']);
        $this->assertFalse($this->proof($headers, true), 'HSTS secure case: header missing');
    }

    public function testHstsIsNotRequiredOnInsecureRequests(): void
    {
        $headers = $this->mandatoryHeaders();
        unset($headers['Strict-Transport-Security']);
        $this->assertTrue($this->proof($headers, false), 'insecure request without HSTS must pass');
        $this->assertFalse($this->proof($headers, true), 'secure request without HSTS must fail');
        $this->assertTrue($this->proof($this->mandatoryHeaders(), false), 'exact HSTS on insecure request is harmless');
    }

    public function testContentTypeOptionsAndFrameOptionsMustBeExact(): void
    {
        $headers = $this->mandatoryHeaders();
        $headers['X-Content-Type-Options'] = 'NOSNIFF';
        $this->assertFalse($this->proof($headers, true), 'X-Content-Type-Options must be exactly nosniff');
        $headers = $this->mandatoryHeaders();
        unset($headers['X-Content-Type-Options']);
        $this->assertFalse($this->proof($headers, true), 'X-Content-Type-Options missing must fail');

        $headers = $this->mandatoryHeaders();
        $headers['X-Frame-Options'] = 'SAMEORIGIN';
        $this->assertFalse($this->proof($headers, true), 'X-Frame-Options must be exactly DENY');
        $headers = $this->mandatoryHeaders();
        unset($headers['X-Frame-Options']);
        $this->assertFalse($this->proof($headers, true), 'X-Frame-Options missing must fail');
    }

    /** @param array<string, string> $headers */
    private function proof(array $headers, bool $secure): bool
    {
        return WorkingStateSecurityHeadersProof::present(new Response(500, $headers), $secure);
    }

    /** @return array<string, string> */
    private function mandatoryHeaders(): array
    {
        return [
            'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store',
            'Strict-Transport-Security' => 'max-age=31536000',
        ];
    }
}
