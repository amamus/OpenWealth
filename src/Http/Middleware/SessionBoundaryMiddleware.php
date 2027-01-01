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

/**
 * Admitted pre-session boundary (M2 Task 1 fix rounds 3–4 / ADR-0013/0014).
 *
 * ONE SessionOperationBudget C begins immediately AFTER counter admission and
 * covers request-time validation, coordination acquire/attempts/sleeps/
 * releases, cleanup, apply revalidation/ini read-back, the conservative
 * session_start reserve, presented/post-start identity checks, the maximum
 * rollback package, and every release. Those fixed packages are reserved
 * before validation/lock/cleanup side effects; lock release is reserved before
 * fopen(). Budget exhaustion therefore cannot partially apply ini settings or
 * start a session. SATURATED and required I/O failures return a contained
 * localized 503 before the controller, with safe decision-point telemetry.
 *
 * The coordination lock is held across cleanup + session_start. A release
 * failure after startup returns 503 and attempts destroy/close rollback.
 * Injected-fault tests verify no active session/file remains; simultaneous
 * native rollback failure is unverified, and no claim says the release failed
 * before startup. No arbitrary-external-mutation, real-SAPI, Apache,
 * cross-user/ACL, or hosting claim is made.
 */
final class SessionBoundaryMiddleware
{
    public function __construct(
        private readonly SessionConfig $config,
        private readonly SessionCleanup $cleanup,
        private readonly SessionMiddleware $sessions,
        private readonly CsrfTokenProvider $csrfTokens,
        private readonly ?Translator $translator = null,
    ) {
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
        try {
            $acquisition = SessionCleanupLock::acquire($this->config->storagePath(), $budget);
            $lock = $acquisition['handle'];
            $releasePackage = $acquisition['release_package'];
            if ($lock === null) {
                $reason = $acquisition['reason'] ?? 'lock';
                $response = $this->saturated($reason, $this->telemetry($budget, $reason, $acquisition['io_failures']));
            } else {
                try {
                    $result = $this->cleanup->runWithBudget($budget, $this->config->cleanupBatch());
                    if ($result['status'] !== SessionCleanup::STATUS_COMPLETE) {
                        $response = $this->saturated($result['reason'] ?? 'io_error', $result);
                    } else {
                        // Spend the pre-reserved apply/start package while still
                        // holding the coordination lock.
                        $this->config->apply($budget);
                    }
                } catch (SessionOperationException $e) {
                    $response = $this->saturated(
                        $e->reason(),
                        is_array($result) ? $result : $this->telemetry($budget, $e->reason())
                    );
                } catch (\Throwable $e) {
                    $throwable = $e;
                }

                $release = SessionCleanupLock::release($lock, $budget, (string)$releasePackage);
                $released = true;
                if ($release['reason'] !== null) {
                    $this->rollbackStartedSession();
                    $reason = $release['reason'];
                    $response = $this->saturated(
                        $reason,
                        is_array($result) ? $result : $this->telemetry($budget, $reason, $release['io_failures'])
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

    private function rollbackStartedSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        try {
            $this->sessions->destroyCurrentSession();
        } catch (\Throwable) {
            // The contained 503 remains the outer contract; no diagnostic or
            // session content is logged. Native close is still attempted.
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
        }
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
