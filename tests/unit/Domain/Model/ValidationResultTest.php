<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Model\ValidationIssue;
use OpenWealth\Domain\Model\ValidationResult;
use OpenWealth\Domain\Model\ValidationSeverity;
use OpenWealth\Tests\Framework\TestCase;

final class ValidationResultTest extends TestCase
{
    public function testEmptyResultIsValidAndComplete(): void
    {
        $result = new ValidationResult();

        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isComplete());
        $this->assertFalse($result->hasMissingInformation());
        $this->assertCount(0, $result->issues());
    }

    public function testErrorIsInvalidAndIncomplete(): void
    {
        $result = ValidationResult::error('schemaVersion', 'validation.schema.version_required');

        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isComplete());
        $this->assertFalse($result->hasMissingInformation());
        $this->assertSame(
            [['fieldPath' => 'schemaVersion', 'code' => 'validation.schema.version_required', 'severity' => 'error']],
            $result->issues()
        );
    }

    public function testMissingInformationIsStructurallyValidButIncomplete(): void
    {
        $result = ValidationResult::missingInformation(
            'incomes[0].amountCents',
            'validation.income.amount.unknown'
        );

        $this->assertTrue($result->isValid());
        $this->assertFalse($result->isComplete());
        $this->assertTrue($result->hasMissingInformation());
        $this->assertSame('missing_information', $result->issues()[0]['severity']);
    }

    public function testMergePreservesIssueOrderWithoutMutatingOperands(): void
    {
        $left = ValidationResult::error('schemaVersion', 'validation.schema.version_required');
        $right = ValidationResult::missingInformation('incomes[0].amountCents', 'validation.income.amount.unknown');

        $merged = $left->merge($right);

        $this->assertCount(1, $left->issues());
        $this->assertCount(1, $right->issues());
        $this->assertCount(2, $merged->issues());
        $this->assertSame('schemaVersion', $merged->issues()[0]['fieldPath']);
        $this->assertSame('incomes[0].amountCents', $merged->issues()[1]['fieldPath']);
        $this->assertFalse($merged->isValid());
        $this->assertTrue($merged->hasMissingInformation());
    }

    public function testIssueRejectsNonTechnicalFieldPathsAndCodes(): void
    {
        $this->assertThrows(
            static fn (): ValidationIssue => new ValidationIssue(
                'income amount',
                'validation.income.amount.required',
                ValidationSeverity::Error
            ),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ValidationIssue => new ValidationIssue(
                'incomes[0].amountCents',
                'Unknown income',
                ValidationSeverity::Error
            ),
            \InvalidArgumentException::class
        );
    }
}
