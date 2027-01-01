<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Security;

/**
 * Outcome of one atomic counter consumption against the workload limits.
 */
final class WorkloadDecision
{
    public function __construct(
        private readonly bool $allowed,
        private readonly int $retryAfterSeconds = 0,
        private readonly bool $capacityExceeded = false,
    ) {
    }

    public function allowed(): bool
    {
        return $this->allowed;
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }

    public function capacityExceeded(): bool
    {
        return $this->capacityExceeded;
    }
}
