<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Builds JSON error responses carrying a stable technical error code.
 *
 * The code is a technical identifier (for example "workload.rate_exceeded"),
 * not user-facing text: translation happens at the application boundary
 * (error controller/templates), which keeps user-facing strings out of the
 * HTTP and infrastructure layers.
 */
final class ErrorResponse
{
    /** @param array<string, string> $headers */
    public static function withCode(int $status, string $code, array $headers = []): Response
    {
        if (preg_match('/^[a-z0-9]+(?:[._][a-z0-9]+)*$/', $code) !== 1) {
            throw new \InvalidArgumentException('invalid technical error code: ' . $code);
        }
        $body = (string)json_encode(['error' => ['code' => $code]]);
        return new Response(
            $status,
            array_merge(['Content-Type' => 'application/json; charset=UTF-8'], $headers),
            $body
        );
    }
}
