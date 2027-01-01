<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

/**
 * ErrorResponse tests (fix round 1, Important 8): stable technical codes plus
 * optional localized equivalent messages from the external dictionaries.
 */
final class ErrorResponseTest extends TestCase
{
    public function testWithCodeKeepsTheStableCodeOnlyBodyWithoutAMessage(): void
    {
        // Immediate-pass characterization: the code-only body shape is the
        // pre-fix-round-1 contract and remains valid when no message is given.
        $response = ErrorResponse::withCode(403, 'csrf.token_missing');
        $this->assertSame(403, $response->status());
        $this->assertSame('application/json; charset=UTF-8', $response->headers()['Content-Type'] ?? null);
        $decoded = json_decode($response->body(), true);
        $this->assertSame(['error' => ['code' => 'csrf.token_missing']], $decoded, 'code-only body must not gain a message key');
    }

    public function testWithCodeIncludesTheMessageWhenProvided(): void
    {
        $response = ErrorResponse::withCode(403, 'csrf.token_missing', [], 'Ihr Sitzungstoken fehlt.');
        $decoded = json_decode($response->body(), true);
        $this->assertSame('csrf.token_missing', $decoded['error']['code'] ?? null, 'the technical code must stay stable');
        $this->assertSame('Ihr Sitzungstoken fehlt.', $decoded['error']['message'] ?? null);
    }

    public function testLocalizedAddsTheDictionaryMessageAndKeepsTheCode(): void
    {
        $root = dirname(__DIR__, 3);
        $translator = new Translator('de-DE', $root . '/translations');
        $response = ErrorResponse::localized(403, 'csrf.token_missing', $translator);
        $decoded = json_decode($response->body(), true);
        $this->assertSame('csrf.token_missing', $decoded['error']['code'] ?? null);
        $this->assertSame($translator->trans('csrf.token_missing'), $decoded['error']['message'] ?? null);
        $this->assertTrue(($decoded['error']['message'] ?? '') !== '', 'a wired translator with dictionary coverage must produce a message');
    }

    public function testLocalizedFallsBackToCodeOnlyWithoutTranslatorOrDictionaryEntry(): void
    {
        // No translator wired: code-only (machine contract stays intact).
        $response = ErrorResponse::localized(404, 'http.not_found', null);
        $decoded = json_decode($response->body(), true);
        $this->assertSame(['error' => ['code' => 'http.not_found']], $decoded);

        // Translator wired but the dictionary lacks the code: code-only
        // fallback, never a raw key name or hardcoded text.
        $root = dirname(__DIR__, 3);
        $translator = new Translator('de-DE', $root . '/translations');
        $response = ErrorResponse::localized(422, 'workload.no_such_code', $translator);
        $decoded = json_decode($response->body(), true);
        $this->assertSame(['error' => ['code' => 'workload.no_such_code']], $decoded, 'missing dictionary entries must fall back to code-only');
    }
}
