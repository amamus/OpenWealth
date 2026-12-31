<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP request value object.
 *
 * Slice 1A implements the minimum contract required by the session
 * middleware (construction plus method/path). The remaining accessors of
 * the Task 1 contract (query, header, body, rawBody, remoteAddr, isSecure)
 * are added by the later slices together with their own failing tests.
 */
final class Request
{
    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $bodyParams
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $server,
        private readonly array $queryParams,
        private readonly array $bodyParams,
        private readonly string $rawBody,
    ) {
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     */
    public static function fromGlobals(array $server, array $query, array $body, string $rawBody): self
    {
        $method = strtoupper(trim((string)($server['REQUEST_METHOD'] ?? 'GET')));
        if ($method === '') {
            $method = 'GET';
        }
        $uri = (string)($server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        return new self($method, $path, $server, $query, $body, $rawBody);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }
}
