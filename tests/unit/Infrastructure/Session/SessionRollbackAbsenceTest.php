<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\Session;

use OpenWealth\Infrastructure\Session\SessionOperationBudget;
use OpenWealth\Infrastructure\Session\SessionRollback;
use OpenWealth\Tests\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/tests/fixtures/session_operation_faults.php';

final class SessionRollbackAbsenceTest extends TestCase
{
    public function testNativeMissingFileProvesAbsenceAndRestoresPreviousHandler(): void
    {
        // Immediate-pass native control; also pins previous-handler restoration.
        [$result, $previousCalls] = $this->invokeAndCheckPreviousHandler($this->missingFile(), null);
        $this->assertTrue($result);
        $this->assertSame(1, $previousCalls);
    }

    public function testUnexpectedNativeOperationWarningIsIndeterminate(): void
    {
        $result = $this->invokeWithFault($this->missingFile(), 'post_unlink_absence_prefix');
        $this->assertNull($result);
    }

    public function testUnexpectedDiagnosticLevelIsIndeterminate(): void
    {
        $result = $this->invokeWithFault($this->missingFile(), 'post_unlink_absence_notice');
        $this->assertNull($result);
    }

    public function testDifferentPathWarningIsIndeterminate(): void
    {
        $result = $this->invokeWithFault($this->missingFile(), 'post_unlink_absence_other_path');
        $this->assertNull($result);
    }

    public function testReadableRemainingFileIsNotAbsent(): void
    {
        // Immediate-pass readable-file control.
        $file = tempnam(sys_get_temp_dir(), 'ow_absence_readable_');
        $this->assertTrue(is_string($file));
        file_put_contents($file, 'x');
        try {
            $this->assertFalse($this->invokeWithFault($file, null));
        } finally {
            @unlink($file);
        }
    }

    public function testMultipleWarningsAreIndeterminate(): void
    {
        // Immediate-pass multiple-diagnostic control.
        $this->assertNull($this->invokeWithFault($this->missingFile(), 'post_unlink_absence_multiple'));
    }

    public function testLocalizedWarningIsIndeterminate(): void
    {
        // Immediate-pass unrecognized-diagnostic control.
        $this->assertNull($this->invokeWithFault($this->missingFile(), 'post_unlink_absence_localized'));
    }

    public function testExceptionIsIndeterminateAndRestoresPreviousHandler(): void
    {
        // Immediate-pass exception/restoration control.
        [$result, $previousCalls] = $this->invokeAndCheckPreviousHandler(
            $this->missingFile(),
            'post_unlink_absence_exception'
        );
        $this->assertNull($result);
        $this->assertSame(1, $previousCalls);
    }

    private function missingFile(): string
    {
        return sys_get_temp_dir() . '/ow_absence_' . bin2hex(random_bytes(8));
    }

    private function invokeWithFault(string $file, ?string $fault): mixed
    {
        putenv($fault === null ? 'OW_SESSION_FAULT' : 'OW_SESSION_FAULT=' . $fault);
        try {
            return $this->invokeAbsence($file);
        } finally {
            putenv('OW_SESSION_FAULT');
        }
    }

    /** @return array{mixed, int} */
    private function invokeAndCheckPreviousHandler(string $file, ?string $fault): array
    {
        $previousCalls = 0;
        set_error_handler(static function (int $errno, string $errstr) use (&$previousCalls): bool {
            $previousCalls++;
            return true;
        });
        try {
            $result = $this->invokeWithFault($file, $fault);
            \trigger_error('previous-handler-check', E_USER_NOTICE);
            return [$result, $previousCalls];
        } finally {
            restore_error_handler();
            putenv('OW_SESSION_FAULT');
        }
    }

    private function invokeAbsence(string $file): mixed
    {
        $budget = new SessionOperationBudget(1);
        $this->assertTrue($budget->reserve(
            SessionOperationBudget::PACKAGE_IDENTITY,
            ['file_get_contents']
        ));
        $rollback = new SessionRollback();
        $method = new \ReflectionMethod($rollback, 'absenceStatus');
        return $method->invoke($rollback, $budget, $file);
    }
}
