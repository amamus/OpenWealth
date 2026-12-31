<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Immutable HTTP response value object.
 *
 * Slice 1A implements the minimum contract required by the session
 * middleware (status and body pass-through). The headers() accessor and
 * the immutable withHeader() are added by later slices together with
 * their own failing tests.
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

    public function body(): string
    {
        return $this->body;
    }
}
