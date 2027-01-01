<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

/** Path-free logout failure retained for contained post-start telemetry. */
final class SessionLogoutException extends \RuntimeException
{
    /** @param list<string> $reasons */
    public function __construct(private readonly array $reasons)
    {
        parent::__construct('session logout failed: ' . implode(',', $reasons));
    }

    /** @return list<string> */
    public function reasons(): array
    {
        return $this->reasons;
    }
}
