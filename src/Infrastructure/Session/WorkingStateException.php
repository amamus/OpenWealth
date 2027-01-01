<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/** Fixed-safe technical failure; never carries payloads, paths, or diagnostics. */
final class WorkingStateException extends \RuntimeException
{
    private const REASONS = [
        'invalid_snapshot',
        'non_canonical_snapshot',
        'snapshot_too_large',
        'revision_overflow',
        'invalid_revision',
        'invalid_client_sequence',
        'invalid_state',
        'method_not_allowed',
        'admission_required',
        'invalid_mode',
        'invalid_locale',
        'revision_conflict',
        'session_closed',
        'close_failed',
        'close_warning',
    ];
    private const OUTCOMES = ['REJECTED', 'UNKNOWN'];

    public function __construct(
        private readonly string $reason,
        private readonly string $outcome = 'REJECTED',
    ) {
        if (!in_array($reason, self::REASONS, true) || !in_array($outcome, self::OUTCOMES, true)) {
            throw new \InvalidArgumentException('Unknown working-state failure category');
        }
        parent::__construct('working_state.' . $reason);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function outcome(): string
    {
        return $this->outcome;
    }
}
