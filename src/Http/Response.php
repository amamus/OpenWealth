<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP response value object.
 *
 * Slice 1A implemented the minimum contract required by the session
 * middleware (status and body pass-through); slice 1B added headers() for
 * throttle responses. The immutable withHeader() is added by the final
 * slice together with its own failing test.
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
}
