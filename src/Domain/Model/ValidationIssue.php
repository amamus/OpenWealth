<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** A stable technical issue; submitted values and descriptive labels are excluded. */
final class ValidationIssue
{
    public function __construct(
        public readonly string $fieldPath,
        public readonly string $code,
        public readonly ValidationSeverity $severity,
    ) {
        if (preg_match('/^[a-z][A-Za-z0-9]*(?:\[\d+\])?(?:\.[a-z][A-Za-z0-9]*(?:\[\d+\])?)*$/', $fieldPath) !== 1) {
            throw new \InvalidArgumentException('Invalid technical field path');
        }
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$/', $code) !== 1) {
            throw new \InvalidArgumentException('Invalid technical issue code');
        }
    }

    /** @return array{fieldPath: string, code: string, severity: string} */
    public function toArray(): array
    {
        return [
            'fieldPath' => $this->fieldPath,
            'code' => $this->code,
            'severity' => $this->severity->value,
        ];
    }
}
