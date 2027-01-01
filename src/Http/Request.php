<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP request value object.
 *
 * Slice 1A implemented the minimum contract required by the session
 * middleware (construction plus method/path); slice 1B added body,
 * rawBody, remoteAddr and header for workload admission. The remaining
 * accessors of the Task 1 contract (query, isSecure) are added by the
 * final slice together with their own failing tests.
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

    /** @return array<string, mixed> */
    public function body(): array
    {
        return $this->bodyParams;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * The immediate peer address. Forwarded headers are deliberately not
     * consulted here; trust decisions belong to the workload middleware.
     */
    public function remoteAddr(): ?string
    {
        $value = $this->server['REMOTE_ADDR'] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Case-insensitive header lookup using the standard CGI server mapping
     * (HTTP_* keys, with CONTENT_TYPE/CONTENT_LENGTH as special cases).
     */
    public function header(string $name): ?string
    {
        $key = strtoupper(str_replace('-', '_', trim($name)));
        if ($key === '') {
            return null;
        }
        $value = ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH')
            ? ($this->server[$key] ?? null)
            : ($this->server['HTTP_' . $key] ?? null);
        return is_string($value) ? $value : null;
    }
}
