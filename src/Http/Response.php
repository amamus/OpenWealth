<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP response value object.
 *
 * Slice 1A implemented the minimum contract required by the session
 * middleware (status and body pass-through); slice 1B added headers() for
 * throttle responses; slice 1C added the immutable withHeader().
 */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly int $status,
        private readonly array $headers = [],
        private readonly string $body = '',
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * Return a NEW instance with the given header set (replacing an
     * existing header of the same name); this instance is unchanged.
     */
    public function withHeader(string $name, string $value): self
    {
        if (trim($name) === '' || str_contains($name, "\r") || str_contains($name, "\n") || str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new \InvalidArgumentException('header names and values must not contain CR/LF');
        }
        $headers = $this->headers;
        $headers[$name] = $value;
        return new self($this->status, $headers, $this->body);
    }
}
