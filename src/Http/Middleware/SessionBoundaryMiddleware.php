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
 * controller. Pre-start failures remain SATURATED. Post-start identity or
 * coordination-release failures return a distinct contained 503, never enter
 * expiry/CSRF/controller, and use classification-aware preservation rollback.
 * RESUMED/UNCERTAIN sessions are never destroyed; PROVEN NEW deletion requires
 * identity verification under a valid rollback coordination lock. FAILED and
 * UNKNOWN are reported truthfully when native rollback or verification fails.
 * Automatic shutdown is not a success mechanism. PHP 8.3, real-SAPI, Apache,
 * cross-user/ACL, arbitrary external mutation and hosting remain unverified.
 */
final class SessionBoundaryMiddleware
{
    private readonly SessionRollback $rollback;

    public function __construct(
        private readonly SessionConfig $config,
        private readonly SessionCleanup $cleanup,
        private readonly SessionMiddleware $sessions,
        private readonly CsrfTokenProvider $csrfTokens,
        private readonly ?Translator $translator = null,
        ?SessionRollback $rollback = null,
    ) {
        $this->rollback = $rollback ?? new SessionRollback();
    }

    public function handle(Request $request, callable $next): Response
    {
        $budget = new SessionOperationBudget($this->config->operationBudget());
        try {
            return $this->handleWithBudget($request, $next, $budget);
        } finally {
            // Response telemetry is captured at the decision point before
            // these unused reserves are returned (ADR-0014/0015).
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
        }

        $lock = null;
        $releasePackage = null;
        $released = false;
        $result = null;
        $response = null;
        $throwable = null;
        $presented = null;
        $started = null;
        $postStartReason = null;
        try {
            $acquisition = SessionCleanupLock::acquire($this->config->storagePath(), $budget);
            $lock = $acquisition['handle'];
            $releasePackage = $acquisition['release_package'];
            if ($lock === null) {
                $reason = $acquisition['reason'] ?? 'lock';
                $response = $this->saturated($reason, $this->telemetry($budget, $reason, $acquisition['io_failures']));
            } else {
                try {
                    // Classification precedes cleanup, apply/start, expiry and
                    // every other mutation of the presented session.
                    $presented = $this->rollback->capturePresented($this->config, $budget);
                    $result = $this->cleanup->runWithBudget($budget, $this->config->cleanupBatch());
                    if ($result['status'] !== SessionCleanup::STATUS_COMPLETE) {
                        $response = $this->saturated($result['reason'] ?? 'io_error', $result);
                    } else {
                        // Spend the pre-reserved apply/start package while still
                        // holding the coordination lock, then capture actual
                        // post-start identity before release or expiry.
                        $this->config->apply($budget);
                        $started = $this->rollback->captureStarted($this->config, $budget);
                        if (($started['complete'] ?? false) !== true) {
                            $postStartReason = (string)($started['reason'] ?? 'identity');
                        }
                    }
                } catch (SessionOperationException $e) {
                    if (is_array($started) || session_status() === PHP_SESSION_ACTIVE) {
                        $postStartReason = $e->reason();
                    } else {
                        $response = $this->saturated(
                            $e->reason(),
                            is_array($result) ? $result : $this->telemetry($budget, $e->reason())
                        );
                    }
                } catch (\Throwable $e) {
                    if (is_array($started) || session_status() === PHP_SESSION_ACTIVE) {
                        $postStartReason = 'io_error';
                    } else {
                        $throwable = $e;
                    }
                }

                $release = SessionCleanupLock::release($lock, $budget, (string)$releasePackage);
                $released = true;
                $postStart = is_array($started) || session_status() === PHP_SESSION_ACTIVE;
                if ($release['reason'] !== null) {
                    if ($postStart) {
                        $postStartReason ??= $release['reason'];
                    } else {
                        $response = $this->saturated(
                            $release['reason'],
                            is_array($result) ? $result : $this->telemetry($budget, $release['reason'], $release['io_failures'])
                        );
                        $throwable = null;
                    }
                }

                if ($postStartReason !== null) {
                    if (!is_array($presented)) {
                        $presented = ['state' => 'UNCERTAIN', 'id' => null, 'file' => null];
                    }
                    if (!is_array($started)) {
                        $started = [
                            'complete' => false,
                            'reason' => 'identity',
                            'original_data' => $_SESSION ?? [],
                        ];
                    }
                    $classification = $this->rollback->classify($presented, $started);
                    try {
                        $rollbackResult = $this->rollback->rollback(
                            $this->config,
                            $budget,
                            $classification,
                            $presented,
                            $started
                        );
                    } catch (\Throwable) {
                        $rollbackResult = [
                            'status' => SessionRollback::STATUS_UNKNOWN,
                            'reason' => 'rollback',
                            'reasons' => ['rollback'],
                            'classification' => $classification,
                        ];
                    }
                    $response = $this->postStartFailure(
                        $postStartReason,
                        is_array($result) ? $result : $this->telemetry($budget, $postStartReason),
                        $rollbackResult
                    );
                    $throwable = null;
                }
            }

            if ($throwable !== null) {
                throw $throwable;
            }
            if ($response instanceof Response) {
                return $response;
            }

            $response = $this->sessions->handle(
                $request,
                function (Request $inner) use ($next): Response {
                    // SessionMiddleware has completed idle/absolute expiry.
                    // Scope covers only the admitted downstream pipeline.
                    $this->csrfTokens->enterRequestScope();
                    try {
                        return $next($inner);
                    } finally {
                        $this->csrfTokens->exitRequestScope();
                    }
                }
            );
            return $this->complete($response, is_array($result) ? $result : $this->telemetry($budget, null));
        } finally {
            if (is_resource($lock) && !$released && is_string($releasePackage)) {
                SessionCleanupLock::release($lock, $budget, $releasePackage);
            }
            // The public wrapper refunds every unused reserve only after the
            // response's decision-point telemetry has been captured.
        }
    }

    /**
     * @param array<string, mixed> $result
     * @param array{status: string, reason: ?string, reasons: list<string>, classification: string} $rollback
     */
    private function postStartFailure(string $reason, array $result, array $rollback): Response
    {
        $response = ErrorResponse::localized(503, 'session.post_start_failed', $this->translator)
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

    /** @param array<string, mixed> $result */
    private function saturated(string $reason, array $result): Response
    {
        return ErrorResponse::localized(503, 'session.cleanup_saturated', $this->translator)
            ->withHeader('X-Session-Cleanup-Status', SessionCleanup::STATUS_SATURATED)
            ->withHeader('X-Session-Cleanup-Reason', $reason)
            ->withHeader('X-Session-Cleanup-Examined', (string)$result['examined'])
            ->withHeader('X-Session-Cleanup-End-Proven', $result['end_proven'] ? 'true' : 'false')
            ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
            ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work']);
    }

    /** @param array<string, mixed> $result */
    private function complete(Response $response, array $result): Response
    {
        return $response
            ->withHeader('X-Session-Cleanup-Status', SessionCleanup::STATUS_COMPLETE)
            ->withHeader('X-Session-Cleanup-Examined', (string)$result['examined'])
            ->withHeader('X-Session-Cleanup-End-Proven', $result['end_proven'] ? 'true' : 'false')
            ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
            ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work']);
    }
}
