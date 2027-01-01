<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/** Stable, path-free operation failure mapped by the online phase/CLI taxonomy. */
final class SessionOperationException extends \RuntimeException
{
    private function __construct(private readonly string $reason)
    {
        parent::__construct('session operation failed: ' . $reason);
    }

    public static function budget(): self
    {
        return new self('budget');
    }

    public static function io(string $operation): self
    {
        return new self('io_' . $operation);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
