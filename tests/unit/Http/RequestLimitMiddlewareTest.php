<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\Middleware\RequestLimitMiddleware;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Request-limit stage tests for fix round 1 (Critical 1): JSON decoding now
 * happens INSIDE this ordered stage at the configured depth, and body size is
 * rejected before any parsing.
 */
final class RequestLimitMiddlewareTest extends TestCase
{
    public function testJsonDepthIsEnforcedAtDecodeTimeInTheOrderedStage(): void
    {
        // Generous body limit so this test isolates DEPTH (size precedence is
        // covered by testBodySizeIsRejectedBeforeAnyJsonParsing).
        $middleware = new RequestLimitMiddleware($this->config(100000, 4));
        $calls = 0;
        $next = $this->spy($calls);

        // Depth exactly at the configured limit: decoded and passed downstream.
        $response = $middleware->handle($this->jsonRequest($this->nestedJson(4)), $next);
        $this->assertSame(200, $response->status());
        $this->assertSame(1, $calls);

        // One level above: rejected with 413 before the controller, and the
        // decoder never allocates beyond the configured depth + 1.
        $response = $middleware->handle($this->jsonRequest($this->nestedJson(5)), $next);
        $this->assertErrorCode($response, 413, 'http.json_depth_exceeded');
        $this->assertSame(1, $calls, 'excessive depth must make zero downstream calls');

        // Far above the decoder cap: still a clean 413, never a crash.
        $response = $middleware->handle($this->jsonRequest($this->nestedJson(600)), $next);
        $this->assertErrorCode($response, 413, 'http.json_depth_exceeded');
        $this->assertSame(1, $calls);
    }

    public function testBodySizeIsRejectedBeforeAnyJsonParsing(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $next = $this->spy($calls);

        // Oversized AND malformed JSON: size wins (413), never 422 — this is
        // the controller probe case from review round 1. Shallow garbage
        // ('x' repeated) is a pure syntax error at depth 1.
        $oversizedMalformed = str_repeat('x', 240); // 240 bytes > 100
        $response = $middleware->handle($this->jsonRequest($oversizedMalformed), $next);
        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $this->assertSame(0, $calls, 'oversize must be rejected before parsing');

        // Exactly at the size limit but malformed: parsing happens and fails
        // with 422 (size check passed, parse check failed).
        $atLimitMalformed = str_repeat('x', 100);
        $response = $middleware->handle($this->jsonRequest($atLimitMalformed), $next);
        $this->assertErrorCode($response, 422, 'http.invalid_json');
        $this->assertSame(0, $calls);

        // One byte over the limit with valid JSON: 413 before parsing.
        $response = $middleware->handle($this->jsonRequest(str_repeat(' ', 101)), $next);
        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $this->assertSame(0, $calls);
    }

    public function testMalformedAndNonObjectJsonAreRejectedInStage(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(1000, 32));
        $calls = 0;
        $next = $this->spy($calls);

        $response = $middleware->handle($this->jsonRequest('{"broken": '), $next);
        $this->assertErrorCode($response, 422, 'http.invalid_json');
        $this->assertSame(0, $calls);

        // Valid JSON but not an object/array: rejected fail-closed.
        $response = $middleware->handle($this->jsonRequest('"just a string"'), $next);
        $this->assertErrorCode($response, 422, 'http.invalid_json');
        $this->assertSame(0, $calls);

        $response = $middleware->handle($this->jsonRequest('42'), $next);
        $this->assertErrorCode($response, 422, 'http.invalid_json');
        $this->assertSame(0, $calls);
    }

    public function testValidJsonBodyIsDecodedAndPassedDownstream(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(1000, 32));
        $seenBody = null;
        $seenRaw = null;
        $next = static function (Request $request) use (&$seenBody, &$seenRaw): Response {
            $seenBody = $request->body();
            $seenRaw = $request->rawBody();
            return new Response(200, [], 'ok');
        };

        $raw = '{"a":{"b":1}}';
        $response = $middleware->handle($this->jsonRequest($raw), $next);
        $this->assertSame(200, $response->status());
        $this->assertSame(['a' => ['b' => 1]], $seenBody, 'the decoded body must reach the controller');
        $this->assertSame($raw, $seenRaw, 'the raw body must be preserved');
    }

    public function testFormBodyPathsAreUnchanged(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 4));
        $calls = 0;
        $next = $this->spy($calls);

        // No content type: form path — raw size and array depth still enforced.
        $response = $middleware->handle($this->formRequest(str_repeat('a', 101), []), $next);
        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $response = $middleware->handle($this->formRequest('a=1', $this->nestedArray(5)), $next);
        $this->assertErrorCode($response, 413, 'http.json_depth_exceeded');
        $response = $middleware->handle($this->formRequest('a=1', $this->nestedArray(4)), $next);
        $this->assertSame(200, $response->status());
        $this->assertSame(1, $calls);
    }

    public function testMultipartWithUnavailableRawBodyIsRejectedEvenWithinDeclaredLimit(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', ['payload' => 'small'], [
                'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                'CONTENT_LENGTH' => '50',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'raw_body_unavailable');
        $this->assertSame(0, $calls);
    }

    public function testMultipartFileInputWithUnavailableRawBodyIsRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], [
                'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                'CONTENT_LENGTH' => '50',
            ], true),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'raw_body_unavailable');
        $this->assertSame(0, $calls);
    }

    public function testParsedUrlencodedInputWithoutRawBodyOrLengthIsRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', ['a' => '1'], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'raw_body_unavailable');
        $this->assertSame(0, $calls);
    }

    public function testParsedUrlencodedInputWithMismatchedDeclaredLengthIsRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', ['a' => '1'], [
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
                'CONTENT_LENGTH' => '10',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'content_length_mismatch');
        $this->assertSame(0, $calls);
    }

    public function testEmptyMultipartWithoutParsedInputIsRejectedWhenLengthIsAbsent(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], ['CONTENT_TYPE' => 'multipart/form-data; boundary=probe']),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'raw_body_unavailable');
        $this->assertSame(0, $calls);
    }

    public function testEmptyMultipartWithoutParsedInputIsRejectedAtZeroLength(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], [
                'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                'CONTENT_LENGTH' => '0',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'raw_body_unavailable');
        $this->assertSame(0, $calls);
    }

    public function testDeclaredOversizeIsRejectedWithoutRawBytes(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], [
                'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                'CONTENT_LENGTH' => '101',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'declared_overflow');
        $this->assertSame(0, $calls);
    }

    public function testPositiveDeclaredLengthWithEmptyRawBodyIsRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], [
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => '1',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'content_length_mismatch');
        $this->assertSame(0, $calls);
    }

    public function testInvalidContentLengthIsRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], ['CONTENT_LENGTH' => '1, 1']),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'invalid_content_length');
        $this->assertSame(0, $calls);
    }

    public function testConflictingTransferEncodingAndContentLengthAreRejected(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('abc', [], [
                'CONTENT_LENGTH' => '3',
                'HTTP_TRANSFER_ENCODING' => 'chunked',
            ]),
            $this->spy($calls)
        );

        $this->assertBodyRejection($response, 'conflicting_framing');
        $this->assertSame(0, $calls);
    }

    public function testContentLengthMustMatchAvailableRawBytes(): void
    {
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        foreach (['2', '4'] as $declared) {
            $response = $middleware->handle(
                $this->framedRequest('abc', [], ['CONTENT_LENGTH' => $declared]),
                $this->spy($calls)
            );
            $this->assertBodyRejection($response, 'content_length_mismatch');
        }
        $this->assertSame(0, $calls);
    }

    public function testChunkedStreamedBodyUsesActualByteCount(): void
    {
        // Immediate-pass status control: streamed max+1 enforcement already
        // works when the raw stream is available; no Content-Length is needed.
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $next = $this->spy($calls);

        $response = $middleware->handle(
            $this->framedRequest(str_repeat('a', 100), [], ['HTTP_TRANSFER_ENCODING' => 'chunked']),
            $next
        );
        $this->assertSame(200, $response->status());
        $this->assertSame(1, $calls);

        $response = $middleware->handle(
            $this->framedRequest(str_repeat('a', 101), [], ['HTTP_TRANSFER_ENCODING' => 'chunked']),
            $next
        );
        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $this->assertSame(1, $calls);
    }

    public function testZeroLengthEmptyBodyRemainsAllowed(): void
    {
        // Immediate-pass control for a genuinely empty, consistently framed body.
        $middleware = new RequestLimitMiddleware($this->config(100, 32));
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', [], ['CONTENT_LENGTH' => '0']),
            $this->spy($calls)
        );

        $this->assertSame(200, $response->status());
        $this->assertSame(1, $calls);
    }

    public function testSizeUnprovenMessageDoesNotClaimKnownOverflow(): void
    {
        $root = dirname(__DIR__, 3);
        $translator = new \OpenWealth\Infrastructure\I18n\Translator('en-GB', $root . '/translations');
        $middleware = new RequestLimitMiddleware($this->config(100, 32), $translator);
        $calls = 0;
        $response = $middleware->handle(
            $this->framedRequest('', ['payload' => 'small'], [
                'CONTENT_TYPE' => 'multipart/form-data; boundary=probe',
                'CONTENT_LENGTH' => '50',
            ]),
            $this->spy($calls)
        );

        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $decoded = json_decode($response->body(), true);
        $this->assertSame(
            'The request body is too large or its size cannot be verified.',
            is_array($decoded) ? ($decoded['error']['message'] ?? null) : null
        );
        $this->assertSame(0, $calls);
    }

    /**
     * Fix round 1 (Important 8): with a translator wired, rejections carry the
     * localized equivalent message from the external dictionaries alongside
     * the stable technical code; without one they stay code-only.
     */
    public function testRejectionsCarryLocalizedMessagesWhenATranslatorIsWired(): void
    {
        $root = dirname(__DIR__, 3);
        $translator = new \OpenWealth\Infrastructure\I18n\Translator('de-DE', $root . '/translations');
        $middleware = new RequestLimitMiddleware($this->config(100, 32), $translator);
        $calls = 0;
        $next = $this->spy($calls);

        $response = $middleware->handle($this->jsonRequest(str_repeat('x', 101)), $next);
        $decoded = json_decode($response->body(), true);
        $this->assertSame(413, $response->status());
        $this->assertSame('http.body_too_large', $decoded['error']['code'] ?? null, 'the technical code must stay stable');
        $this->assertSame($translator->trans('http.body_too_large'), $decoded['error']['message'] ?? null, 'the localized message must come from the external dictionary');
        $this->assertSame(0, $calls);

        // Without a translator the response stays code-only.
        $plain = new RequestLimitMiddleware($this->config(100, 32));
        $response = $plain->handle($this->jsonRequest(str_repeat('x', 101)), $next);
        $decoded = json_decode($response->body(), true);
        $this->assertSame(['error' => ['code' => 'http.body_too_large']], $decoded, 'no translator must mean code-only');
    }

    // ------------------------------------------------------------------

    /** @param array<string, mixed> $http */
    private function config(int $maxBodyBytes, int $maxJsonDepth): array
    {
        return ['http' => ['max_body_bytes' => $maxBodyBytes, 'max_json_depth' => $maxJsonDepth]];
    }

    /** @param array<string, mixed> $server */
    private function framedRequest(string $rawBody, array $body, array $server, bool $hasParsedFiles = false): Request
    {
        return Request::fromGlobals(
            array_merge([
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/calculate',
                'REMOTE_ADDR' => '203.0.113.7',
            ], $server),
            [],
            $body,
            $rawBody,
            $hasParsedFiles
        );
    }

    private function jsonRequest(string $rawBody): Request
    {
        return Request::fromGlobals(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/calculate', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '203.0.113.7'],
            [],
            [],
            $rawBody
        );
    }

    private function formRequest(string $rawBody, array $body): Request
    {
        return Request::fromGlobals(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/calculate', 'REMOTE_ADDR' => '203.0.113.7'],
            [],
            $body,
            $rawBody
        );
    }

    /** JSON object nested exactly $levels deep (decoded depth() equals $levels). */
    private function nestedJson(int $levels): string
    {
        return str_repeat('{"n":', $levels) . '1' . str_repeat('}', $levels);
    }

    private function nestedArray(int $levels): array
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

    private function spy(int &$calls): callable
    {
        return static function (Request $request) use (&$calls): Response {
            $calls++;
            return new Response(200, [], 'ok');
        };
    }

    private function assertErrorCode(Response $response, int $status, string $code): void
    {
        $this->assertSame($status, $response->status(), 'unexpected status; body: ' . $response->body());
        $decoded = json_decode($response->body(), true);
        $this->assertSame($code, is_array($decoded) ? ($decoded['error']['code'] ?? null) : null, 'unexpected code; body: ' . $response->body());
    }

    private function assertBodyRejection(Response $response, string $reason): void
    {
        $this->assertErrorCode($response, 413, 'http.body_too_large');
        $this->assertSame($reason, $response->headers()['X-Request-Body-Rejection'] ?? null);
    }
}
