<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** Immutable, deterministically ordered validation and missing-information state. */
final class ValidationResult
{
    /** @var list<ValidationIssue> */
    private readonly array $issues;

    /** @param list<ValidationIssue> $issues */
    public function __construct(array $issues = [])
    {
        if (!array_is_list($issues)) {
            throw new \InvalidArgumentException('Validation issues must be a list');
        }
        foreach ($issues as $issue) {
            if (!$issue instanceof ValidationIssue) {
                throw new \InvalidArgumentException('Invalid validation issue');
            }
        }
        $this->issues = array_values($issues);
    }

    public static function error(string $fieldPath, string $code): self
    {
        return new self([new ValidationIssue($fieldPath, $code, ValidationSeverity::Error)]);
    }

    public static function missingInformation(string $fieldPath, string $code): self
    {
        return new self([new ValidationIssue($fieldPath, $code, ValidationSeverity::MissingInformation)]);
    }

    public function merge(self $other): self
    {
        return new self(array_merge($this->issues, $other->issues));
    }

    public function isValid(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === ValidationSeverity::Error) {
                return false;
            }
        }
        return true;
    }

    public function isComplete(): bool
    {
        return $this->issues === [];
    }

    public function hasMissingInformation(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === ValidationSeverity::MissingInformation) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array{fieldPath: string, code: string, severity: string}> */
    public function issues(): array
    {
        return array_map(
            static fn (ValidationIssue $issue): array => $issue->toArray(),
            $this->issues
        );
    }
}
