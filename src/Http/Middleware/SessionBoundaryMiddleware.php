<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\SessionCleanup;
use OpenWealth\Infrastructure\Session\SessionCleanupLock;
use OpenWealth\Infrastructure\Session\SessionConfig;
use OpenWealth\Infrastructure\Session\SessionOperationBudget;
use OpenWealth\Infrastructure\Session\SessionOperationException;
use OpenWealth\Infrastructure\Session\SessionRollback;
use OpenWealth\Infrastructure\Session\WorkingStateException;

/**
 * Admitted pre-session boundary (M2 Task 1 fix rounds 3–5 / ADR-0013–0015).
 *
 * ONE SessionOperationBudget C begins immediately AFTER counter admission and
 * covers validation, coordination, cleanup, apply/ini read-back, the native
 * start reserve, presented/post-start identity checks, maximum rollback and
 * every release. Fixed packages are reserved before side effects; unused
 * reserves are refunded only after decision-point telemetry.
 *
 * The coordinated sequence remains acquire lock → bounded initial cleanup →
 * native session_start while holding the lock → checked release → expiry/CSRF/
 * controller. Pre-start failures return SATURATED before apply/start. Post-
 * start identity, coordination-release and expiry failures return a distinct
 * contained 503, prevent CSRF scope/controller execution, and attempt
 * classification-aware rollback. COMPLETE requires every required pass, I/O
 * operation and release to succeed. RESUMED/UNCERTAIN sessions are never
 * destroyed; PROVEN NEW deletion requires identity verification under a valid
 * rollback coordination lock. FAILED/UNKNOWN telemetry makes no unproven claim
 * about final session/file state. Automatic shutdown is not a success mechanism.
 *
 * There is ONE explicit initial-lock release path after the guarded pre/start
 * phase, not an ignored outer-finally release. Primary, release and rollback
 * reasons are retained independently. PHP 8.3, real-SAPI, Apache, cross-user/
 * ACL, arbitrary external mutation and hosting remain unverified.
 */
final class SessionBoundaryMiddleware
{
    private readonly SessionRollback $rollback;
    private readonly ?\Closure $preExpiryGuard;

    public function __construct(
        private readonly SessionConfig $config,
        private readonly SessionCleanup $cleanup,
        private readonly SessionMiddleware $sessions,
        private readonly CsrfTokenProvider $csrfTokens,
        private readonly ?Translator $translator = null,
        ?SessionRollback $rollback = null,
        ?callable $preExpiryGuard = null,
    ) {
        $this->rollback = $rollback ?? new SessionRollback();
        $this->preExpiryGuard = $preExpiryGuard === null ? null : \Closure::fromCallable($preExpiryGuard);
    }

    public function handle(Request $request, callable $next): Response
    {
        $budget = new SessionOperationBudget($this->config->operationBudget());
        try {
            return $this->handleWithBudget($request, $next, $budget);
        } finally {
            // Only unused-budget refunds remain here. Response telemetry was
            // captured at the decision point; no lock release is ignored.
            $budget->refundUnused('apply_start');
            $budget->refundUnused(SessionOperationBudget::PACKAGE_IDENTITY);
            $budget->refundUnused(SessionOperationBudget::PACKAGE_ROLLBACK);
            $budget->refundUnused(SessionOperationBudget::PACKAGE_ROLLBACK_LOCK);
        }
    }

    private function handleWithBudget(Request $request, callable $next, SessionOperationBudget $budget): Response
    {
        // Reserve the ENTIRE apply/start, identity and maximum rollback
        // packages BEFORE validation, lock or cleanup side effects. Budget
        // exhaustion is therefore detectable before apply/session_start.
        if (!$budget->reserve('apply_start', SessionOperationBudget::applyStartOperations())) {
            return $this->saturated('budget', $this->telemetry($budget, 'budget'));
        }
        if (!$budget->reserve(SessionOperationBudget::PACKAGE_IDENTITY, SessionOperationBudget::identityOperations())) {
            return $this->saturated('budget', $this->telemetry($budget, 'budget'));
        }
        if (!$budget->reserve(SessionOperationBudget::PACKAGE_ROLLBACK, SessionOperationBudget::rollbackOperations())) {
            return $this->saturated('budget', $this->telemetry($budget, 'budget'));
        }
        if (!$budget->reserve(SessionOperationBudget::PACKAGE_ROLLBACK_LOCK, SessionOperationBudget::lockOperations())) {
            return $this->saturated('budget', $this->telemetry($budget, 'budget'));
        }

        try {
            $this->config->validateStorage($budget);
        } catch (SessionOperationException $e) {
            return $this->saturated($e->reason(), $this->telemetry($budget, $e->reason()));
        } catch (\Throwable) {
            return $this->saturated('io_error', $this->telemetry($budget, 'io_error', 1));
        }

        $lock = null;
        $releasePackage = null;
        $result = null;
        $presented = null;
        $started = null;
        $primaryReason = null;
        $ioFailures = 0;

        // Guard every operation through actual post-start identity capture.
        // The single explicit initial-lock release below is reached on every
        // normal and exceptional path after an acquisition returned a handle.
        try {
            $acquisition = SessionCleanupLock::acquire($this->config->storagePath(), $budget);
            $lock = $acquisition['handle'];
            $releasePackage = $acquisition['release_package'];
            if ($lock === null) {
                $primaryReason = (string)($acquisition['reason'] ?? 'lock');
                $ioFailures = $acquisition['io_failures'];
            } else {
                try {
                    // Classification precedes cleanup, apply/start, expiry and
                    // every other mutation of the presented session.
                    $presented = $this->rollback->capturePresented($this->config, $budget);
                    $result = $this->cleanup->runWithBudget($budget, $this->config->cleanupBatch());
                    if ($result['status'] !== SessionCleanup::STATUS_COMPLETE) {
                        $primaryReason = (string)($result['reason'] ?? 'io_error');
                    } else {
                        // Spend the pre-reserved apply/start package while still
                        // holding the coordination lock, then capture actual
                        // post-start identity before release or expiry.
                        $this->config->apply($budget);
                        $started = $this->rollback->captureStarted($this->config, $budget);
                        if (($started['complete'] ?? false) !== true) {
                            $primaryReason = (string)($started['reason'] ?? 'identity');
                        }
                    }
                } catch (SessionOperationException $e) {
                    $primaryReason = $e->reason();
                } catch (\Throwable) {
                    $primaryReason = 'io_error';
                    $ioFailures++;
                }
            }
        } catch (SessionOperationException $e) {
            $primaryReason = $e->reason();
        } catch (\Throwable) {
            $primaryReason = 'io_error';
            $ioFailures++;
        }

        $releaseReason = null;
        $releaseReasons = [];
        if (is_resource($lock) && is_string($releasePackage)) {
            try {
                $release = SessionCleanupLock::release($lock, $budget, $releasePackage);
                $releaseReason = $release['reason'];
                $releaseReasons = $release['reasons'];
                $ioFailures += $release['io_failures'];
            } catch (\Throwable) {
                // Valid native handles should not throw, but a combined
                // exceptional path must still retain a truthful reason.
                $releaseReason = 'io_error';
                $releaseReasons = ['io_error'];
                $ioFailures++;
            }
        }
        if ($primaryReason === null && $releaseReason !== null) {
            $primaryReason = $releaseReason;
        }

        if ($primaryReason !== null) {
            $telemetry = is_array($result) ? $result : $this->telemetry($budget, $primaryReason, $ioFailures);
            $postStart = is_array($started) || session_status() === PHP_SESSION_ACTIVE;
            if ($postStart) {
                return $this->rollbackResponse(
                    $budget,
                    $primaryReason,
                    $telemetry,
                    $presented,
                    $started,
                    $releaseReason,
                    $releaseReasons
                );
            }
            return $this->saturated($primaryReason, $telemetry, $releaseReason, $releaseReasons);
        }

        // First perform fresh/corrupt/future/expired cleanup WITHOUT touching
        // activity for a valid unexpired session. Expiry therefore takes
        // precedence over working-state validation and cannot be blocked by it.
        try {
            $this->sessions->enforceExpiry(false);
        } catch (\Throwable) {
            return $this->rollbackResponse(
                $budget,
                'io_expiry',
                is_array($result) ? $result : $this->telemetry($budget, 'io_expiry', 1),
                $presented,
                $started,
                null,
                []
            );
        }

        // Validate surviving unexpired state before any activity touch, CSRF
        // scope, or controller. Rejection preserves Task 1 timestamps and is
        // not COMPLETE; no rollback mutation is attempted.
        if ($this->preExpiryGuard !== null) {
            try {
                ($this->preExpiryGuard)($request);
            } catch (WorkingStateException $error) {
                return ErrorResponse::localized(422, 'validation.working_state_invalid', $this->translator)
                    ->withHeader('X-Working-State-Reason', $error->reason())
                    ->withHeader('X-Working-State-Outcome', $error->outcome());
            }
        }

        // Recheck the inclusive boundaries, then perform the legacy activity
        // touch only after the guard. Failures retain the post-start taxonomy.
        try {
            $this->sessions->touchActivity();
        } catch (\Throwable) {
            return $this->rollbackResponse(
                $budget,
                'io_expiry',
                is_array($result) ? $result : $this->telemetry($budget, 'io_expiry', 1),
                $presented,
                $started,
                null,
                []
            );
        }

        $this->csrfTokens->enterRequestScope();
        try {
            $response = $next($request);
        } catch (SessionLogoutException $e) {
            $classification = is_array($presented) && is_array($started)
                ? $this->rollback->classify($presented, $started)
                : SessionRollback::CLASS_UNCERTAIN;
            $reasons = $e->reasons();
            $reason = $reasons[0];
            return $this->postStartFailure(
                $reason,
                is_array($result) ? $result : $this->telemetry($budget, $reason),
                [
                    'status' => SessionRollback::STATUS_UNKNOWN,
                    'reason' => $reason,
                    'reasons' => $reasons,
                    'classification' => $classification,
                ],
                null,
                [],
                'session.logout_failed'
            )->withHeader('X-Session-Logout-Status', SessionRollback::STATUS_UNKNOWN);
        } finally {
            $this->csrfTokens->exitRequestScope();
        }
        return $this->complete($response, is_array($result) ? $result : $this->telemetry($budget, null));
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, mixed>|null $presented
     * @param array<string, mixed>|null $started
     * @param list<string> $releaseReasons
     */
    private function rollbackResponse(
        SessionOperationBudget $budget,
        string $reason,
        array $result,
        ?array $presented,
        ?array $started,
        ?string $releaseReason,
        array $releaseReasons,
    ): Response {
        $presented ??= ['state' => 'UNCERTAIN', 'id' => null, 'file' => null];
        $started ??= [
            'complete' => false,
            'reason' => 'identity',
            'original_data' => $_SESSION ?? [],
        ];
        $classification = $this->rollback->classify($presented, $started);
        try {
            $rollback = $this->rollback->rollback(
                $this->config,
                $budget,
                $classification,
                $presented,
                $started
            );
        } catch (\Throwable) {
            $rollback = [
                'status' => SessionRollback::STATUS_UNKNOWN,
                'reason' => 'rollback',
                'reasons' => ['rollback'],
                'classification' => $classification,
            ];
        }
        return $this->postStartFailure($reason, $result, $rollback, $releaseReason, $releaseReasons);
    }

    /**
     * @param array<string, mixed> $result
     * @param array{status: string, reason: ?string, reasons: list<string>, classification: string} $rollback
     * @param list<string> $releaseReasons
     */
    private function postStartFailure(
        string $reason,
        array $result,
        array $rollback,
        ?string $releaseReason = null,
        array $releaseReasons = [],
        string $errorCode = 'session.post_start_failed',
    ): Response {
        $response = ErrorResponse::localized(503, $errorCode, $this->translator)
            ->withHeader('X-Session-Cleanup-Status', 'FAILED')
            ->withHeader('X-Session-Failure-Phase', 'POST_START')
            ->withHeader('X-Session-Cleanup-Reason', $reason)
            ->withHeader('X-Session-Cleanup-Examined', (string)$result['examined'])
            ->withHeader('X-Session-Cleanup-End-Proven', $result['end_proven'] ? 'true' : 'false')
            ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
            ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work'])
            ->withHeader('X-Session-Rollback-Status', $rollback['status'])
            ->withHeader('X-Session-Rollback-Classification', $rollback['classification']);
        if ($rollback['reason'] !== null) {
            $response = $response->withHeader('X-Session-Rollback-Reason', $rollback['reason']);
        }
        if ($rollback['reasons'] !== []) {
            $response = $response->withHeader('X-Session-Rollback-Reasons', implode(',', $rollback['reasons']));
        }
        if ($releaseReason !== null) {
            $response = $response->withHeader('X-Session-Release-Reason', $releaseReason);
        }
        if ($releaseReasons !== []) {
            $response = $response->withHeader('X-Session-Release-Reasons', implode(',', $releaseReasons));
        }
        return $response;
    }

    /**
     * @return array{status: string, reason: ?string, examined: int, removed: int, delete_failures: int, io_failures: int, locked: int, end_proven: bool, remaining_work: int, max_work: int}
     */
    private function telemetry(SessionOperationBudget $budget, ?string $reason, int $ioFailures = 0): array
    {
        return [
            'status' => $reason === null ? SessionCleanup::STATUS_COMPLETE : SessionCleanup::STATUS_SATURATED,
            'reason' => $reason,
            'examined' => 0,
            'removed' => 0,
            'delete_failures' => 0,
            'io_failures' => $ioFailures,
            'locked' => 0,
            'end_proven' => false,
            'remaining_work' => $budget->remainingWork(),
            'max_work' => $budget->maxWork(),
        ];
    }

    /**
     * @param array<string, mixed> $result
     * @param list<string> $releaseReasons
     */
    private function saturated(
        string $reason,
        array $result,
        ?string $releaseReason = null,
        array $releaseReasons = [],
    ): Response {
        $response = ErrorResponse::localized(503, 'session.cleanup_saturated', $this->translator)
            ->withHeader('X-Session-Cleanup-Status', SessionCleanup::STATUS_SATURATED)
            ->withHeader('X-Session-Failure-Phase', 'PRE_START')
            ->withHeader('X-Session-Cleanup-Reason', $reason)
            ->withHeader('X-Session-Cleanup-Examined', (string)$result['examined'])
            ->withHeader('X-Session-Cleanup-End-Proven', $result['end_proven'] ? 'true' : 'false')
            ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
            ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work'])
            ->withHeader('X-Session-Rollback-Status', 'NOT_REQUIRED');
        if ($releaseReason !== null) {
            $response = $response->withHeader('X-Session-Release-Reason', $releaseReason);
        }
        if ($releaseReasons !== []) {
            $response = $response->withHeader('X-Session-Release-Reasons', implode(',', $releaseReasons));
        }
        return $response;
    }

    /** @param array<string, mixed> $result */
    private function complete(Response $response, array $result): Response
    {
        return $response
            ->withHeader('X-Session-Cleanup-Status', SessionCleanup::STATUS_COMPLETE)
            ->withHeader('X-Session-Cleanup-Examined', (string)$result['examined'])
            ->withHeader('X-Session-Cleanup-End-Proven', $result['end_proven'] ? 'true' : 'false')
            ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
            ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work'])
            ->withHeader('X-Session-Rollback-Status', 'NOT_REQUIRED');
    }
}
