<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\SessionCleanup;
use OpenWealth\Infrastructure\Session\SessionConfig;

/**
 * Pre-session boundary stage (M2 Task 1, fix round 3 — Risk A + Important 3,
 * ADR-0013): bounded cleanup BEFORE session_start, serialized with it.
 *
 * Pipeline position (outer to inner): every-request counter admission →
 * THIS stage → HTTPS enforcement → request limits → route matching →
 * descriptor validation → CSRF → controller. The admission therefore
 * precedes ALL session side effects: a request rejected at admission
 * (429/503) creates no session file and performs no cleanup, and a
 * saturation rejection here prevents session_start entirely.
 *
 * Order inside this stage:
 *   1. validateStorage() — the store boundary is re-validated at request
 *      time (fixed-cost stat calls; a failure throws and is contained by
 *      the kernel boundary as a decorated 500).
 *   2. Acquire the same-store coordination lock (.cleanup.lock — inside the
 *      already approved private store, owner-only 0600, EMPTY: no session
 *      IDs, no planning data, no copies of session content) with a BOUNDED
 *      nonblocking flock (5 attempts, 10 ms apart). Unacquirable → explicit
 *      SATURATED 503 (retry), never concurrent cleanup.
 *   3. One bounded SessionCleanup pass (operation budget C from
 *      SessionConfig::cleanupMaxWork(), deletion cap cleanupBatch()).
 *      SATURATED (budget or deletion cap exhausted before proven END) →
 *      contained localized 503 BEFORE session_start: no session file, no
 *      controller call — never a successful-looking capped pass and never
 *      silent starvation.
 *   4. SessionConfig::apply() (ini verification + session_start) while still
 *      holding the lock, so the cleanup→start transition is serialized
 *      against cooperating requests. The lock is released immediately after
 *      start; the native per-session file lock protects in-flight sessions
 *      from later passes (locked files are skipped and counted truthfully).
 *   5. SessionMiddleware enforces idle/absolute expiry on the active session.
 *
 * No safety is claimed under arbitrary EXTERNAL mutation of the store:
 * cooperating requests serialize via the lock; foreign processes are
 * outside the threat model recorded in ADR-0013.
 */
final class SessionBoundaryMiddleware
{
    private const LOCK_FILENAME = '.cleanup.lock';
    private const LOCK_ATTEMPTS = 5;
    private const LOCK_RETRY_MICROSECONDS = 10000;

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

        $lock = $this->acquireCoordinationLock();
        if ($lock === null) {
            return $this->saturated();
        }
        try {
            $result = $this->cleanup->run($this->config->cleanupMaxWork(), $this->config->cleanupBatch());
            if ($result['status'] !== SessionCleanup::STATUS_COMPLETE) {
                // Explicit SATURATED: never continue to session_start on a
                // capped, incomplete pass.
                return $this->saturated();
            }
            // session_start while still holding the coordination lock.
            $this->config->apply();
        } finally {
            $this->releaseCoordinationLock($lock);
        }

        // Session expiry (idle/absolute) on the now-active session.
        return $this->sessions->handle($request, $next);
    }

    /**
     * Contained, localized 503 for every saturation path (stable technical
     * code; the message comes only from the external de/en dictionaries).
     */
    private function saturated(): Response
    {
        return ErrorResponse::localized(503, 'session.cleanup_saturated', $this->translator);
    }

    /**
     * Bounded nonblocking acquisition of the same-store coordination lock.
     * The lock file lives inside the already approved private store, is
     * forced to owner-only 0600 on every acquisition and stays EMPTY — it
     * contains no session IDs, no planning data and no copies of session
     * content (ADR-0013).
     *
     * @return resource|null
     */
    private function acquireCoordinationLock(): mixed
    {
        $path = rtrim($this->config->storagePath(), '/\\') . '/' . self::LOCK_FILENAME;
        for ($attempt = 0; $attempt < self::LOCK_ATTEMPTS; $attempt++) {
            $handle = @fopen($path, 'c');
            if ($handle === false) {
                return null;
            }
            // Owner-only mode is enforced on every acquisition (this also
            // repairs a mode changed by external action); failure fails closed.
            if (!@chmod($path, 0600)) {
                fclose($handle);
                return null;
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }
            fclose($handle);
            if ($attempt < self::LOCK_ATTEMPTS - 1) {
                usleep(self::LOCK_RETRY_MICROSECONDS);
            }
        }
        return null;
    }

    /** @param resource $lock */
    private function releaseCoordinationLock(mixed $lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
