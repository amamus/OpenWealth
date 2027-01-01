<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;

/**
 * Rejects excessive request bodies and JSON nesting before any controller
 * work (M2 Task 1; prompt §58/§61 resource limits).
 *
 * Body size is measured on the raw body; nesting depth is measured
 * iteratively on the parsed body array (the outermost array counts as
 * depth 1), so deeply nested input never reaches controller code.
 * Violations return 413 with a technical error code and never invoke the
 * next callable.
 */
final class RequestLimitMiddleware
{
    private readonly int $maxBodyBytes;
    private readonly int $maxJsonDepth;

    /** @param array<string, mixed> $config full application config (uses the 'http' section) */
    public function __construct(array $config)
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
        if (strlen($request->rawBody()) > $this->maxBodyBytes) {
            return ErrorResponse::withCode(413, 'http.body_too_large');
        }
        if ($this->depth($request->body()) > $this->maxJsonDepth) {
            return ErrorResponse::withCode(413, 'http.json_depth_exceeded');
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
