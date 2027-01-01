<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Rejects excessive request bodies and JSON nesting before any controller
 * work (M2 Task 1; prompt §58/§61 resource limits).
 *
 * Fix round 1 (Critical 1): this stage owns JSON decoding. The application-
 * owned raw read is hard-bounded to max_body_bytes + 1 bytes; this does NOT
 * prevent SAPI form/multipart parsing before public/index.php, so host
 * post_max_size remains a separate required layer. JSON is decoded HERE at
 * the configured depth (decoder limit max_json_depth + 1 admits exactly the
 * configured depth), never earlier in the composition root. Every rejection
 * returns FROM THIS STAGE before route matching: counter admission and session
 * initialization have already run (ADR-0013), and no controller code is invoked.
 *
 * Content-Length is strictly validated and checked against available raw bytes,
 * but never replaces streamed measurement. If PHP consumed multipart input and
 * left the raw stream empty, its size is unavailable and the request fails
 * closed with 413 instead of being misclassified as a zero-byte body.
 *
 * Nesting depth is additionally measured iteratively on the parsed body
 * array (the outermost array counts as depth 1) as a guard for already-
 * parsed form bodies. Violations return 413/422 with a technical error code
 * and never invoke the next callable.
 */
final class RequestLimitMiddleware
{
    private readonly int $maxBodyBytes;
    private readonly int $maxJsonDepth;

    /** @param array<string, mixed> $config full application config (uses the 'http' section) */
    public function __construct(array $config, private readonly ?Translator $translator = null)
    {
        $http = $config['http'] ?? [];
        if (!is_array($http)) {
            throw new \InvalidArgumentException('http config section must be an array');
        }
        $this->maxBodyBytes = self::positiveInt($http['max_body_bytes'] ?? 65536, 'http.max_body_bytes');
        $this->maxJsonDepth = self::positiveInt($http['max_json_depth'] ?? 32, 'http.max_json_depth');
    }

    public function handle(Request $request, callable $next): Response
    {
        $contentType = $request->header('Content-Type');
        $rejection = $this->validateBodyFraming($request, $contentType);
        if ($rejection !== null) {
            return $rejection;
        }

        if ($request->rawBody() !== '' && is_string($contentType) && str_contains(strtolower($contentType), 'application/json')) {
            try {
                // Decoder limit maxJsonDepth + 1: json_decode refuses nesting
                // at or above its limit, so this admits exactly the configured
                // depth and refuses one level above it.
                $decoded = json_decode($request->rawBody(), true, $this->maxJsonDepth + 1, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                $isDepth = str_contains(strtolower($e->getMessage()), 'depth');
                return ErrorResponse::localized(
                    $isDepth ? 413 : 422,
                    $isDepth ? 'http.json_depth_exceeded' : 'http.invalid_json',
                    $this->translator
                );
            }
            if (!is_array($decoded)) {
                // Valid JSON that is not an object/array (scalar, null).
                return ErrorResponse::localized(422, 'http.invalid_json', $this->translator);
            }
            $request = $request->withBody($decoded);
        }

        // Depth guard for already-parsed (form) bodies; for JSON bodies the
        // decoder cap above already guarantees this cannot fire.
        if ($this->depth($request->body()) > $this->maxJsonDepth) {
            return ErrorResponse::localized(413, 'http.json_depth_exceeded', $this->translator);
        }
        return $next($request);
    }

    private function validateBodyFraming(Request $request, ?string $contentType): ?Response
    {
        $transferEncoding = $request->header('Transfer-Encoding');
        $contentLength = $request->header('Content-Length');
        if ($transferEncoding !== null && $contentLength !== null) {
            return $this->rejectBody('conflicting_framing');
        }

        $declaredLength = null;
        if ($contentLength !== null) {
            $normalized = $this->normalizedContentLength($contentLength);
            if ($normalized === null) {
                return $this->rejectBody('invalid_content_length');
            }
            $declaredLength = (int)$normalized;
            if ($declaredLength > $this->maxBodyBytes) {
                return $this->rejectBody('declared_overflow');
            }
        }

        $rawLength = strlen($request->rawBody());
        if ($rawLength > $this->maxBodyBytes) {
            return $this->rejectBody('stream_overflow');
        }

        $isMultipart = is_string($contentType)
            && str_contains(strtolower($contentType), 'multipart/form-data');
        $hasParsedInput = $request->hasParsedInput();
        if ($rawLength === 0) {
            // PHP may consume multipart input before application code runs,
            // leaving php://input empty. In that case an untrusted length
            // header cannot prove the real size; fail closed rather than
            // misclassifying the request as a zero-byte body.
            if ($isMultipart && $hasParsedInput) {
                return $this->rejectBody('raw_body_unavailable');
            }
            if ($transferEncoding !== null) {
                return $this->rejectBody('raw_body_unavailable');
            }
            if ($declaredLength !== null && $declaredLength > 0) {
                return $this->rejectBody('content_length_mismatch');
            }
            if ($declaredLength === 0 && $hasParsedInput) {
                return $this->rejectBody('content_length_mismatch');
            }
        }

        if ($declaredLength !== null && $declaredLength !== $rawLength) {
            return $this->rejectBody('content_length_mismatch');
        }
        return null;
    }

    private function normalizedContentLength(string $value): ?string
    {
        if (preg_match('/\A[0-9]+\z/', $value) !== 1) {
            return null;
        }
        $normalized = ltrim($value, '0');
        $normalized = $normalized === '' ? '0' : $normalized;
        $maximum = (string)PHP_INT_MAX;
        if (strlen($normalized) > strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)
        ) {
            return null;
        }
        return $normalized;
    }

    private function rejectBody(string $reason): Response
    {
        return ErrorResponse::localized(413, 'http.body_too_large', $this->translator)
            ->withHeader('X-Request-Body-Rejection', $reason);
    }

    /** @param array<string, mixed> $body */
    private function depth(array $body): int
    {
        $max = 0;
        $stack = [[$body, 1]];
        while ($stack !== []) {
            [$value, $depth] = array_pop($stack);
            if ($depth > $max) {
                $max = $depth;
            }
            foreach ($value as $item) {
                if (is_array($item)) {
                    $stack[] = [$item, $depth + 1];
                }
            }
        }
        return $max;
    }

    private static function positiveInt(mixed $value, string $key): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("{$key} must be a positive integer");
        }
        return $value;
    }
}
