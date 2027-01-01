<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\SessionCleanup;
use OpenWealth\Infrastructure\Session\SessionCleanupLock;
use OpenWealth\Infrastructure\Session\SessionConfig;

/**
 * Pre-session boundary stage (M2 Task 1, fix round 3 — Risk A + Important 3,
 * ADR-0013): bounded cleanup BEFORE session_start, serialized with it.
 *
 * Pipeline position (outer to inner): every-request counter admission →
 * THIS stage → HTTPS enforcement → request limits → route matching →
 * descriptor validation → CSRF → controller. Admission therefore precedes
 * ALL session side effects. SATURATED cleanup, required I/O failure, or lock
 * failure produces a contained localized 503 and never reaches the controller.
 *
 * The coordination lock is held across cleanup + session_start. A release
 * failure after startup is contained as 503 and the just-started session is
 * destroyed/closed before the response; this is a rollback of observable
 * state, not a claim that the release failure happened before session_start.
 * No safety is claimed under arbitrary EXTERNAL mutation of the store.
 */
final class SessionBoundaryMiddleware
{
    public function __construct(
        private readonly SessionConfig $config,
        private readonly SessionCleanup $cleanup,
        private readonly SessionMiddleware $sessions,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        // Re-validate the store boundary at request time (fail closed).
        $this->config->validateStorage();

        $acquisition = SessionCleanupLock::acquire($this->config->storagePath());
        $lock = $acquisition['handle'];
        if ($lock === null) {
            return $this->saturated($acquisition['reason'] ?? 'lock');
        }

        $result = null;
        $response = null;
        $throwable = null;
        try {
            $result = $this->cleanup->run($this->config->cleanupMaxWork(), $this->config->cleanupBatch());
            if ($result['status'] !== SessionCleanup::STATUS_COMPLETE) {
                // END plus failed required I/O is still SATURATED, never success.
                $response = $this->saturated($result['reason'] ?? 'io_error', $result);
            } else {
                // session_start while still holding the coordination lock.
                $this->config->apply();
            }
        } catch (\Throwable $e) {
            $throwable = $e;
        }

        $release = SessionCleanupLock::release($lock);
        if ($release['reason'] !== null) {
            $this->rollbackStartedSession();
            return $this->saturated($release['reason'], is_array($result) ? $result : null);
        }
        if ($throwable !== null) {
            throw $throwable;
        }
        if ($response instanceof Response) {
            return $response;
        }

        // Session expiry (idle/absolute) on the now-active session.
        return $this->sessions->handle($request, $next);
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
     * Contained, localized 503 for every saturation path (stable technical
     * code; the message comes only from the external de/en dictionaries).
     * Operation telemetry contains no paths, session IDs or user data.
     *
     * @param array<string, mixed>|null $result
     */
    private function saturated(string $reason, ?array $result = null): Response
    {
        $response = ErrorResponse::localized(503, 'session.cleanup_saturated', $this->translator)
            ->withHeader('X-Session-Cleanup-Reason', $reason);
        if ($result !== null) {
            $response = $response
                ->withHeader('X-Session-Cleanup-Remaining-Work', (string)$result['remaining_work'])
                ->withHeader('X-Session-Cleanup-Max-Work', (string)$result['max_work']);
        }
        return $response;
    }
}
