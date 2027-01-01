<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP request value object.
 *
 * Slice 1A implemented the minimum contract required by the session
 * middleware (construction plus method/path); slice 1B added body, rawBody,
 * remoteAddr and header for workload admission; slice 1C added query and
 * isSecure for routing and HTTPS enforcement; fix round 1 added queryString
 * (safe redirect preservation) and withBody (JSON decoding inside the
 * ordered request-limit stage). Parsed-file presence is retained as a boolean
 * only, so raw-body-unavailable detection never needs upload temporary paths.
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
        private readonly string $queryString,
        private readonly bool $hasParsedFiles,
    ) {
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     */
    public static function fromGlobals(array $server, array $query, array $body, string $rawBody, bool $hasParsedFiles = false): self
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
        // Raw query string, preserved for safe HTTPS redirects. parse_url()
        // already neutralises raw control characters (CR/LF/tab become '_');
        // the security-headers middleware strips any residual control bytes
        // before the value reaches a Location header.
        $rawQuery = parse_url($uri, PHP_URL_QUERY);
        $queryString = is_string($rawQuery) ? $rawQuery : '';
        return new self($method, $path, $server, $query, $body, $rawBody, $queryString, $hasParsedFiles);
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

    /** Whether SAPI-parsed fields or files exist while the raw stream may be unavailable. */
    public function hasParsedInput(): bool
    {
        return $this->bodyParams !== [] || $this->hasParsedFiles;
    }

    /**
     * The raw query string (without the leading '?'), or '' when the request
     * URI carried no query. Used to preserve the query across HTTPS redirects.
     */
    public function queryString(): string
    {
        return $this->queryString;
    }

    /**
     * Return a NEW instance with the given decoded body (used by the
     * request-limit stage after JSON decoding). Every other component —
     * method, path, server, query params, raw body, query string — is
     * preserved; this instance is unchanged.
     *
     * @param array<string, mixed> $body
     */
    public function withBody(array $body): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->server,
            $this->queryParams,
            $body,
            $this->rawBody,
            $this->queryString,
            $this->hasParsedFiles
        );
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

    /**
     * Query parameter as a string, or the default when absent or not a
     * string (array values never leak through as strings).
     */
    public function query(string $key, ?string $default = null): ?string
    {
        $value = $this->queryParams[$key] ?? null;
        return is_string($value) ? $value : $default;
    }

    /**
     * Whether the request arrived over HTTPS, from the server environment
     * (never from client-supplied forwarding headers).
     */
    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? null;
        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }
        return (string)($this->server['SERVER_PORT'] ?? '') === '443';
    }
}
