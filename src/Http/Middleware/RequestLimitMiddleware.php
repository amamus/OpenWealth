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
 * Fix round 1 (Critical 1): this stage now owns JSON decoding. Body size is
 * rejected FIRST on the raw body (which the composition root reads with a
 * hard bound of max_body_bytes + 1 bytes, so no unbounded allocation ever
 * happens); JSON is then decoded HERE, inside the ordered pipeline stage, at
 * the configured depth (decoder limit max_json_depth + 1 admits exactly the
 * configured depth) — never earlier in the composition root and never at the
 * decoder's default depth. Every rejection returns FROM THIS STAGE before
 * route matching: counter admission and session initialization have already
 * run (exact order documented in the kernel/bootstrap docblocks and ADR-0013),
 * and no router or controller code is invoked.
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
        // Size FIRST: oversize is rejected before any JSON parsing.
        if (strlen($request->rawBody()) > $this->maxBodyBytes) {
            return ErrorResponse::localized(413, 'http.body_too_large', $this->translator);
        }

        $contentType = $request->header('Content-Type');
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
