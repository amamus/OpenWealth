<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;

/**
 * ADR-0015 classification-aware rollback regressions. Every request uses the
 * real composition root and actual native files handler in an isolated PHP
 * subprocess. Faults exist only at portable operation boundaries; no session
 * storage is mocked and no production test flag exists.
 */
final class SessionRollbackTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testResumedSessionSurvivesPostStartUnlockFault(): void
    {
        $this->assertResumedPreservation('boundary_unlock', 'io_unlock');
    }

    public function testResumedSessionSurvivesPostStartCloseFault(): void
    {
        $this->assertResumedPreservation('boundary_close', 'io_close');
    }

    public function testResumedSessionSimultaneousAbortFailureIsTruthy(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        $marker = 'RESUMED-ABORT-FAILURE';
        try {
            $setup = $this->establishMarkerSession($sessionStorage, $workloadStorage, $marker);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'fault' => 'boundary_unlock,rollback_abort',
                'probe_mutation' => 'PROBE-MUST-NOT-BE-WRITTEN',
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertSame($setup['id'], $out['session_id']);
            $this->assertTrue($out['session_active'], 'the injected abort returned false without closing; telemetry must not claim otherwise');
            $this->assertTrue(is_file($setup['file']), 'no impossible no-file claim is allowed after abort failure');
            $contents = (string)file_get_contents($setup['file']);
            $this->assertTrue(str_contains($contents, $marker), 'teardown must retain the original marker');
            $this->assertFalse(str_contains($contents, 'PROBE-MUST-NOT-BE-WRITTEN'), 'teardown must not write the probe mutation back');
            $this->assertTrue($out['marker_preserved']);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'FAILED', 'RESUMED', 'session_abort');

            // Clearing the fault proves the same native session remains usable;
            // this does not retroactively turn the FAILED abort into success.
            $recovery = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(200, $recovery['status']);
            $this->assertSame(1, $recovery['spy_calls']);
            $this->assertSame($setup['id'], $recovery['session_id']);
            $this->assertTrue($recovery['marker_preserved']);
            $this->assertFalse(str_contains((string)file_get_contents($setup['file']), 'PROBE-MUST-NOT-BE-WRITTEN'));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testUncertainPostStartIdentityIsPreservedAndReportedUnknown(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        $marker = 'UNCERTAIN-IDENTITY';
        try {
            $setup = $this->establishMarkerSession($sessionStorage, $workloadStorage, $marker);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'fault' => 'post_start_stat',
                'probe_mutation' => 'PROBE-UNCERTAIN',
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame($setup['id'], $out['session_id']);
            $this->assertTrue(is_file($setup['file']));
            $this->assertSame($setup['hash'], hash_file('sha256', $setup['file']), 'uncertain rollback must not write request-local changes');
            $this->assertSame($setup['dev'], stat($setup['file'])['dev'] ?? null);
            $this->assertSame($setup['ino'], stat($setup['file'])['ino'] ?? null);
            $this->assertTrue($out['marker_preserved']);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_stat', 'UNKNOWN', 'UNCERTAIN', 'identity');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testProvenNewSessionRollsBackOnlyItsOwnFileAndCookie(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock',
                'probe_mutation' => 'PROBE-NEW',
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $newId = $out['session_id'];
            $this->assertTrue(is_string($newId) && $newId !== '');
            $this->assertFalse(is_file($sessionStorage . '/sess_' . $newId), 'only the proven new file may be absent after successful rollback');
            $this->assertControlUnchanged($control);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertSame(1, $this->eventCount($out, 'unlink'));
            $this->assertSame(1, $this->eventCount($out, 'cookie_expire'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'ROLLED_BACK', 'NEW', null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPostUnlinkAbsenceCheckErrorIsUnknownNotRolledBack(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock,post_unlink_absence_read',
                'probe_mutation' => 'PROBE-ABSENCE-CHECK-ERROR',
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $newFile = $sessionStorage . '/sess_' . $out['session_id'];
            $this->assertFalse(is_file($newFile), 'the real unlink succeeded; only the absence proof is indeterminate');
            $this->assertControlUnchanged($control);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'UNKNOWN', 'NEW', 'identity');
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertSame(1, $this->eventCount($out, 'unlink'));
            $this->assertSame(1, $this->eventCount($out, 'cookie_expire'));
            $this->assertSame(1, $this->eventCount($out, 'absence_read'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'session_regenerate_id']);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testNewSessionSimultaneousUnlinkFailureReportsFailed(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock,rollback_unlink',
                'probe_mutation' => 'PROBE-NEW-UNLINK-FAILURE',
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $newFile = $sessionStorage . '/sess_' . $out['session_id'];
            $this->assertTrue(is_file($newFile), 'the injected unlink returned false without deleting; FAILED must match that reality');
            $this->assertFalse(str_contains((string)file_get_contents($newFile), 'PROBE-NEW-UNLINK-FAILURE'));
            $this->assertControlUnchanged($control);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertSame(1, $this->eventCount($out, 'unlink'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'FAILED', 'NEW', 'io_unlink');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testNewSessionSimultaneousAbortFailureDoesNotWriteProbe(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock,rollback_abort',
                'probe_mutation' => 'PROBE-NEW-ABORT-FAILURE',
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertTrue($out['session_active'], 'abort failure leaves the native session active in this injected run');
            $newFile = $sessionStorage . '/sess_' . $out['session_id'];
            $this->assertTrue(is_file($newFile));
            $this->assertFalse(str_contains((string)file_get_contents($newFile), 'PROBE-NEW-ABORT-FAILURE'), 'teardown must not write the new-session probe back');
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertControlUnchanged($control);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'FAILED', 'NEW', 'session_abort');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testNewSessionRollbackLockCloseFailureRetainsBothReasons(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock,rollback_lock_close',
                'probe_mutation' => 'PROBE-NEW-LOCK-CLOSE',
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertFalse(is_file($sessionStorage . '/sess_' . $out['session_id']), 'unlink succeeded before the independent rollback-close fault');
            $this->assertControlUnchanged($control);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertSame(1, $this->eventCount($out, 'unlink'));
            $this->assertSame(1, $this->eventCount($out, 'cookie_expire'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'FAILED', 'NEW', 'io_close');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPreStartRealpathFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_realpath', 'io_realpath', 849);
    }

    public function testPreStartIsDirFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_is_dir', 'io_is_dir', 845);
    }

    public function testPreStartFilepermsFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_fileperms', 'io_fileperms', 844);
    }

    public function testPreStartFileownerFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_fileowner', 'io_fileowner', 842);
    }

    public function testPreStartIsWritableFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_is_writable', 'io_is_writable', 841);
    }

    public function testPreStartIniGetFaultIsSaturatedWithExactTelemetry(): void
    {
        $this->assertValidationFault('request_ini_get', 'io_ini_get', 840);
    }

    public function testPreStartLockOpenFaultHasExactRefundTelemetry(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['operation_budget'] = 1000;
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'lock_open',
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: []);
            $this->assertFalse(is_file($sessionStorage . '/.cleanup.lock'));
            // 1000 - reserves 149 - validation 11 - lock package 6 + four
            // unused operations refunded after fopen failed = 838.
            $this->assertPreStartTaxonomy($out, 'io_open', 838, 0, 'false');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPreStartCleanupFaultHasExactBudgetTelemetry(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['operation_budget'] = 1000;
            $expired = $sessionStorage . '/sess_expired';
            file_put_contents($expired, 'expired');
            touch($expired, time() - 28800 - 3600);
            clearstatcache();
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'cleanup_unlink',
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertTrue(is_file($expired), 'failed unlink leaves the expired file for recovery');
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: [], 'no new session may be created');
            // Fixed reserves/validation/initial coordination = 166. Cleanup
            // of lock + one expired entry costs 25, leaving 809 at decision.
            $this->assertPreStartTaxonomy($out, 'io_unlink', 809, 2, 'true');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPreStartPrimaryAndReleaseFaultsRetainBothReasons(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['operation_budget'] = 1000;
            $expired = $sessionStorage . '/sess_expired';
            file_put_contents($expired, 'expired');
            touch($expired, time() - 28800 - 3600);
            clearstatcache();
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'cleanup_unlink,boundary_unlock',
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertPreStartTaxonomy($out, 'io_unlink', 809, 2, 'true');
            $this->assertSame('io_unlock', $out['headers']['X-Session-Release-Reason'] ?? null);
            $this->assertSame('io_unlock', $out['headers']['X-Session-Release-Reasons'] ?? null);
            $this->assertTrue(is_file($expired));
            $this->assertCount(1, glob($sessionStorage . '/sess_*') ?: []);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPostStartPrimaryReleaseAndAbortFaultsRetainAllReasons(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        $marker = 'COMBINED-POST-START';
        try {
            $setup = $this->establishMarkerSession($sessionStorage, $workloadStorage, $marker);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'fault' => 'post_start_stat,boundary_unlock,rollback_abort',
                'probe_mutation' => 'PROBE-COMBINED',
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertTrue($out['session_active']);
            $this->assertTrue(is_file($setup['file']));
            $contents = (string)file_get_contents($setup['file']);
            $this->assertTrue(str_contains($contents, $marker));
            $this->assertFalse(str_contains($contents, 'PROBE-COMBINED'));
            $this->assertPostStartTaxonomy($out, 'io_stat', 'FAILED', 'UNCERTAIN', 'session_abort');
            $this->assertSame('io_unlock', $out['headers']['X-Session-Release-Reason'] ?? null);
            $this->assertSame('io_unlock', $out['headers']['X-Session-Release-Reasons'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testExpiryFailureUsesPreservationAwarePostStartRollback(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        $marker = 'EXPIRY-ROLLBACK';
        try {
            // The controller ages last_activity AFTER expiry ran in the setup
            // request. The file itself stays fresh, so initial cleanup does
            // not delete it; the next request reaches logical expiry.
            $setup = $this->establishMarkerSession($sessionStorage, $workloadStorage, $marker, 3600);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'fault' => 'expiry_regenerate',
                'probe_mutation' => 'PROBE-EXPIRY',
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame($setup['id'], $out['session_id']);
            $this->assertTrue(is_file($setup['file']));
            $this->assertSame($setup['hash'], hash_file('sha256', $setup['file']));
            $this->assertTrue($out['marker_preserved']);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertSame(1, $this->eventCount($out, 'session_regenerate_id'), 'the injected expiry attempt is distinct from rollback');
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire']);
            $this->assertPostStartTaxonomy($out, 'io_expiry', 'PRESERVED', 'RESUMED', null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testRollbackLockAcquisitionFailureCannotExpireCookieOrUnlink(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $control = $this->createControlFile($sessionStorage);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'boundary_unlock,rollback_lock_open',
                'probe_mutation' => 'PROBE-LOCK-OPEN',
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(1, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $newFile = $sessionStorage . '/sess_' . $out['session_id'];
            $this->assertTrue(is_file($newFile), 'no valid rollback lock means no unlink');
            $this->assertFalse(str_contains((string)file_get_contents($newFile), 'PROBE-LOCK-OPEN'));
            $this->assertControlUnchanged($control);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, 'io_unlock', 'UNKNOWN', 'NEW', 'io_open');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLockAcquisitionExceptionIsContainedBeforeStart(): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['operation_budget'] = 1000;
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => 'lock_flock_exception',
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls']);
            $this->assertSame(0, $out['session_start_calls']);
            $this->assertFalse($out['session_active']);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: []);
            $this->assertTrue(is_file($sessionStorage . '/.cleanup.lock'));
            // Only the unused unlock unit is refunded after the exceptional
            // flock and checked close: 1000-149-11-6+1 = 835.
            $this->assertPreStartTaxonomy($out, 'io_flock', 835, 0, 'false');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    private function assertValidationFault(string $fault, string $reason, int $remaining): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        try {
            $override = $this->override($sessionStorage, $workloadStorage);
            $override['session']['operation_budget'] = 1000;
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $override,
                'spy_route' => true,
                'fault' => $fault,
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status'], $fault);
            $this->assertSame(0, $out['spy_calls'], $fault);
            $this->assertSame(0, $out['session_start_calls'], $fault);
            $this->assertFalse($out['session_active'], $fault);
            $this->assertTrue($out['session_ini_unchanged'], $fault);
            $this->assertSame([], glob($sessionStorage . '/sess_*') ?: [], $fault);
            $this->assertFalse(is_file($sessionStorage . '/.cleanup.lock'), $fault);
            $this->assertPreStartTaxonomy($out, $reason, $remaining, 0, 'false');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    private function assertResumedPreservation(string $fault, string $reason): void
    {
        $sessionStorage = $this->tempDir();
        $workloadStorage = $this->tempDir();
        $marker = 'RESUMED-' . $fault;
        try {
            $setup = $this->establishMarkerSession($sessionStorage, $workloadStorage, $marker);
            $out = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'fault' => $fault,
                'probe_mutation' => 'PROBE-' . $fault,
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);

            $this->assertNull($out['threw'], json_encode($out['threw']));
            $this->assertSame(503, $out['status']);
            $this->assertSame(0, $out['spy_calls'], 'post-start failure must prevent controller execution');
            $this->assertSame(1, $out['session_start_calls'], 'serialization expressly permits this post-start failure');
            $this->assertSame($setup['id'], $out['session_id']);
            $this->assertTrue(is_file($setup['file']), 'a resumed pre-existing file must not be destroyed');
            $afterStat = stat($setup['file']);
            $this->assertSame($setup['dev'], $afterStat['dev'] ?? null);
            $this->assertSame($setup['ino'], $afterStat['ino'] ?? null);
            $this->assertSame($setup['hash'], hash_file('sha256', $setup['file']), 'abort must discard the probe without changing file bytes');
            $contents = (string)file_get_contents($setup['file']);
            $this->assertTrue(str_contains($contents, $marker));
            $this->assertFalse(str_contains($contents, 'PROBE-' . $fault));
            $this->assertFalse($out['session_active']);
            $this->assertTrue($out['marker_preserved']);
            $this->assertFalse($out['probe_mutation_present']);
            $this->assertSame(1, $this->eventCount($out, 'session_abort'));
            $this->assertForbiddenEvents($out, ['session_destroy', 'unlink', 'cookie_expire', 'session_regenerate_id']);
            $this->assertPostStartTaxonomy($out, $reason, 'PRESERVED', 'RESUMED', null);

            // Clear the fault and prove the same session remains usable.
            $recovery = $this->runHarness([
                'mode' => 'run',
                'config_override' => $setup['override'],
                'spy_route' => true,
                'session_id' => $setup['id'],
                'expected_marker' => $marker,
                'server' => $this->server('GET', '/spy'),
            ]);
            $this->assertSame(200, $recovery['status']);
            $this->assertSame(1, $recovery['spy_calls']);
            $this->assertSame(1, $recovery['session_start_calls']);
            $this->assertSame($setup['id'], $recovery['session_id']);
            $this->assertTrue($recovery['marker_preserved']);
            $this->assertFalse(str_contains((string)file_get_contents($setup['file']), 'PROBE-' . $fault));
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /** @return array{override: array<string, mixed>, id: string, file: string, dev: int, ino: int, hash: string} */
    private function establishMarkerSession(string $sessionStorage, string $workloadStorage, string $marker, int $lastActivityOlder = 0): array
    {
        $override = $this->override($sessionStorage, $workloadStorage);
        $setup = $this->runHarness([
            'mode' => 'run',
            'config_override' => $override,
            'spy_route' => true,
            'spy_marker' => $marker,
            'spy_last_activity_older' => $lastActivityOlder,
            'expected_marker' => $marker,
            'server' => $this->server('GET', '/spy'),
        ]);
        $this->assertNull($setup['threw'], json_encode($setup['threw']));
        $this->assertSame(200, $setup['status']);
        $this->assertSame(1, $setup['spy_calls']);
        $this->assertSame(1, $setup['session_start_calls']);
        $this->assertTrue($setup['marker_preserved']);
        $id = $setup['session_id'];
        $this->assertTrue(is_string($id) && $id !== '');
        $file = $sessionStorage . '/sess_' . $id;
        $this->assertTrue(is_file($file));
        $stat = stat($file);
        $hash = hash_file('sha256', $file);
        $this->assertTrue(is_array($stat) && isset($stat['dev'], $stat['ino']) && is_int($stat['dev']) && is_int($stat['ino']));
        $this->assertTrue(is_string($hash));
        return ['override' => $override, 'id' => $id, 'file' => $file, 'dev' => $stat['dev'], 'ino' => $stat['ino'], 'hash' => $hash];
    }

    /** @return array{file: string, dev: int, ino: int, hash: string} */
    private function createControlFile(string $sessionStorage): array
    {
        $file = $sessionStorage . '/sess_control';
        file_put_contents($file, "CONTROL-MARKER\n");
        touch($file, time());
        clearstatcache();
        $stat = stat($file);
        $hash = hash_file('sha256', $file);
        $this->assertTrue(is_array($stat) && is_int($stat['dev'] ?? null) && is_int($stat['ino'] ?? null));
        $this->assertTrue(is_string($hash));
        return ['file' => $file, 'dev' => $stat['dev'], 'ino' => $stat['ino'], 'hash' => $hash];
    }

    /** @param array{file: string, dev: int, ino: int, hash: string} $control */
    private function assertControlUnchanged(array $control): void
    {
        $this->assertTrue(is_file($control['file']), 'the control pre-existing file must never be touched');
        $stat = stat($control['file']);
        $this->assertSame($control['dev'], $stat['dev'] ?? null);
        $this->assertSame($control['ino'], $stat['ino'] ?? null);
        $this->assertSame($control['hash'], hash_file('sha256', $control['file']));
        $this->assertSame("CONTROL-MARKER\n", file_get_contents($control['file']));
    }

    /** @param array<string, mixed> $out */
    private function assertPreStartTaxonomy(array $out, string $reason, int $remaining, int $examined, string $end): void
    {
        $this->assertSame('session.cleanup_saturated', $this->errorCode($out['body']));
        $headers = $out['headers'];
        $this->assertSame('SATURATED', $headers['X-Session-Cleanup-Status'] ?? null);
        $this->assertSame('PRE_START', $headers['X-Session-Failure-Phase'] ?? null);
        $this->assertSame($reason, $headers['X-Session-Cleanup-Reason'] ?? null);
        $this->assertSame((string)$examined, $headers['X-Session-Cleanup-Examined'] ?? null);
        $this->assertSame($end, $headers['X-Session-Cleanup-End-Proven'] ?? null);
        $this->assertSame((string)$remaining, $headers['X-Session-Cleanup-Remaining-Work'] ?? null);
        $this->assertSame('1000', $headers['X-Session-Cleanup-Max-Work'] ?? null);
        $this->assertSame('NOT_REQUIRED', $headers['X-Session-Rollback-Status'] ?? null);
        $this->assertTrue(str_contains($headers['Content-Security-Policy'] ?? '', "frame-ancestors 'none'"));
        $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
    }

    /** @param array<string, mixed> $out */
    private function assertPostStartTaxonomy(array $out, string $primaryReason, string $rollbackStatus, string $classification, ?string $rollbackReason): void
    {
        $this->assertSame('session.post_start_failed', $this->errorCode($out['body']));
        $headers = $out['headers'];
        $this->assertSame('FAILED', $headers['X-Session-Cleanup-Status'] ?? null);
        $this->assertSame('POST_START', $headers['X-Session-Failure-Phase'] ?? null);
        $this->assertSame($primaryReason, $headers['X-Session-Cleanup-Reason'] ?? null);
        $this->assertSame($rollbackStatus, $headers['X-Session-Rollback-Status'] ?? null);
        $this->assertSame($classification, $headers['X-Session-Rollback-Classification'] ?? null);
        $this->assertSame($rollbackReason, $headers['X-Session-Rollback-Reason'] ?? null);
        $this->assertTrue(str_contains($headers['Content-Security-Policy'] ?? '', "frame-ancestors 'none'"));
        $this->assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('no-store', $headers['Cache-Control'] ?? null);
    }

    /** @param array<string, mixed> $out @param list<string> $events */
    private function assertForbiddenEvents(array $out, array $events): void
    {
        foreach ($events as $event) {
            $this->assertSame(0, $this->eventCount($out, $event), $event . ' is forbidden for this rollback classification');
        }
    }

    /** @param array<string, mixed> $out */
    private function eventCount(array $out, string $event): int
    {
        $events = $out['session_events'] ?? [];
        return is_array($events) ? count(array_keys($events, $event, true)) : 0;
    }

    /** @param array<string, string> $extra @return array<string, string> */
    private function server(string $method, string $uri, array $extra = []): array
    {
        return array_merge([
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTPS' => 'on',
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function override(string $sessionStorage, string $workloadStorage): array
    {
        return [
            'session' => ['storage_path' => $sessionStorage],
            'workload' => [
                'storage_path' => $workloadStorage,
                'client_hash_key' => bin2hex(random_bytes(32)),
            ],
        ];
    }

    private function errorCode(string $body): ?string
    {
        $decoded = json_decode($body, true);
        return is_array($decoded) ? ($decoded['error']['code'] ?? null) : null;
    }

    /** @param array<string, mixed> $job @return array<string, mixed> */
    private function runHarness(array $job): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_rollback_job_');
        if ($jobFile === false) {
            $this->fail('could not create rollback job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Fixtures/pipeline_harness.php', $jobFile, dirname(__DIR__, 3)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start rollback harness process');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        @unlink($jobFile);
        $out = json_decode($stdout, true);
        if (!is_array($out) || $exit !== 0) {
            $this->fail("rollback harness failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        $this->assertSame('', trim($stderr), 'rollback subprocess stderr must be empty or explicitly classified');
        return $out;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/ow_rollback_' . bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function cleanupTempDirs(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
