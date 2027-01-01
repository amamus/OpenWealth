<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\Request;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;

/**
 * Anonymous working-state storage inside the already-admitted native session.
 * This class never starts/reopens a session, changes handlers, or accesses
 * session files. Task 1 owns startup, timestamps, expiry, CSRF, and logout;
 * LocaleNegotiator alone writes locale.
 */
final class WorkingStateStore
{
    private const TOP_LEVEL_KEYS = ['created_at', 'last_activity', 'csrf_token', 'locale', 'working_state'];
    private const WORKING_KEYS = ['revision', 'mode', 'snapshot_json'];
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private readonly SessionClosePort $closePort;
    /** @var \WeakMap<object, true> */
    private \WeakMap $closedGenerations;

    public function __construct(
        private readonly WorkingStateCodec $codec,
        private readonly CsrfTokenProvider $csrfTokens,
        private readonly LocaleNegotiator $locales,
        ?SessionClosePort $closePort = null,
    ) {
        $this->closePort = $closePort ?? new NativeSessionClose();
        $this->closedGenerations = new \WeakMap();
    }

    /**
     * @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, client_sequence: int, locale: string, commit: string}
     */
    public function read(Request $request, mixed $clientSequence): array
    {
        $this->assertAdmitted();
        $sequence = WorkingStateRevision::assertClientSequence($clientSequence);
        return $this->result($this->currentState(), $sequence, 'NOT_ATTEMPTED');
    }

    /**
     * Copy validated request-local state, optionally check expected revision,
     * and close on EVERY admitted exit before any simulation spy can run.
     * The provider guard proves Task 1 admission, not CSRF validation; route
     * composition must place non-GET controllers after CsrfMiddleware.
     *
     * @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, client_sequence: int, locale: string, commit: string}
     */
    public function readForSimulation(
        Request $request,
        mixed $expectedRevision,
        mixed $clientSequence,
    ): array {
        $generation = $this->assertAdmitted();
        try {
            $current = $this->currentState();
            $sequence = WorkingStateRevision::assertClientSequence($clientSequence);
            if ($expectedRevision !== null) {
                $expected = WorkingStateRevision::assertRevision($expectedRevision);
                $this->assertRevisionMatch($current, $expected);
            }
            $copy = [
                'revision' => $current['revision'],
                'mode' => $current['mode'],
                'snapshot' => $current['snapshot'],
                'snapshot_json' => $current['snapshot_json'],
                'locale' => $current['locale'],
            ];
            return $this->result($copy, $sequence, 'COMPLETE');
        } finally {
            $this->close($generation);
        }
    }

    /**
     * Compare-and-swap a canonical snapshot and/or mode, then explicitly close
     * the admitted native session so the commit outcome is not left to shutdown.
     *
     * @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, client_sequence: int, locale: string, commit: string}
     */
    public function write(
        Request $request,
        mixed $snapshotJson,
        mixed $mode,
        mixed $expectedRevision,
        mixed $clientSequence,
    ): array {
        $generation = $this->assertAdmitted();
        try {
            if (in_array($request->method(), self::SAFE_METHODS, true)) {
                throw new WorkingStateException('method_not_allowed');
            }
            $current = $this->currentState();
            $expected = WorkingStateRevision::assertRevision($expectedRevision);
            $sequence = WorkingStateRevision::assertClientSequence($clientSequence);
            $this->assertRevisionMatch($current, $expected);

            $candidateSnapshot = null;
            $candidateJson = null;
            if ($snapshotJson !== null) {
                if (!is_string($snapshotJson)) {
                    throw new WorkingStateException('invalid_snapshot');
                }
                $decoded = $this->codec->decode($snapshotJson);
                $candidateSnapshot = $decoded['snapshot'];
                $candidateJson = $decoded['json'];
            }
            if ($mode !== null && (!is_string($mode) || !in_array($mode, ['quick', 'expert'], true))) {
                throw new WorkingStateException('invalid_mode');
            }

            $newMode = $mode ?? $current['mode'];
            $newJson = $snapshotJson === null ? $current['snapshot_json'] : $candidateJson;
            $newSnapshot = $snapshotJson === null ? $current['snapshot'] : $candidateSnapshot;
            if ($current['mode'] === null && $newMode === null && $newJson !== null) {
                throw new WorkingStateException('invalid_mode');
            }

            // Revalidate while the same admitted native session lock is held.
            $latest = $this->currentState();
            $this->assertRevisionMatch($latest, $expected);
            if ($latest['mode'] !== $current['mode'] || $latest['snapshot_json'] !== $current['snapshot_json']) {
                throw new WorkingStateException('revision_conflict');
            }

            $mutates = $newMode !== $current['mode'] || $newJson !== $current['snapshot_json'];
            $revision = $mutates
                ? WorkingStateRevision::increment($current['revision'])
                : $current['revision'];
            if ($mutates) {
                $_SESSION['working_state'] = [
                    'revision' => $revision,
                    'mode' => $newMode,
                    'snapshot_json' => $newJson,
                ];
            }

            return $this->result([
                'revision' => $revision,
                'mode' => $newMode,
                'snapshot' => $newSnapshot,
                'snapshot_json' => $newJson,
                'locale' => $this->locales->locale(),
            ], $sequence, 'COMPLETE');
        } finally {
            $this->close($generation);
        }
    }

    /**
     * Locale-only mutation through the shared LocaleNegotiator. The canonical
     * snapshot bytes and revision are preserved; null never means clear here.
     *
     * @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, client_sequence: int, locale: string, commit: string}
     */
    public function selectLocale(
        Request $request,
        mixed $locale,
        mixed $expectedRevision,
        mixed $clientSequence,
    ): array {
        $generation = $this->assertAdmitted();
        try {
            if (in_array($request->method(), self::SAFE_METHODS, true)) {
                throw new WorkingStateException('method_not_allowed');
            }
            $current = $this->currentState();
            $expected = WorkingStateRevision::assertRevision($expectedRevision);
            $sequence = WorkingStateRevision::assertClientSequence($clientSequence);
            $this->assertRevisionMatch($current, $expected);
            if (!is_string($locale) || !in_array($locale, ['de-DE', 'en-GB'], true)) {
                throw new WorkingStateException('invalid_locale');
            }

            $latest = $this->currentState();
            $this->assertRevisionMatch($latest, $expected);
            if ($latest['snapshot_json'] !== $current['snapshot_json'] || $latest['mode'] !== $current['mode']) {
                throw new WorkingStateException('revision_conflict');
            }
            $this->locales->select($locale);
            $current['locale'] = $this->locales->locale();
            return $this->result($current, $sequence, 'COMPLETE');
        } finally {
            $this->close($generation);
        }
    }

    /**
     * Read-only validation after native start and expiry cleanup, but BEFORE
     * activity touch, CSRF request scope, or controller execution. Every
     * surviving snapshot still undergoes the full bounded canonical read.
     *
     * @internal Called only by the composed boundary guard; the historical
     * method name is retained for composition compatibility.
     */
    public function validateBeforeExpiry(): void
    {
        if (!is_array($_SESSION)) {
            throw new WorkingStateException('invalid_state');
        }
        // Task 1 stamps a genuinely fresh session inside enforceExpiry().
        // Empty means no keys to reject; every nonempty state is fully read.
        if ($_SESSION === []) {
            return;
        }
        $this->currentState();
    }

    private function assertAdmitted(): object
    {
        try {
            $generation = $this->csrfTokens->requestGeneration();
        } catch (\Throwable) {
            throw new WorkingStateException('admission_required');
        }
        if (isset($this->closedGenerations[$generation])) {
            throw new WorkingStateException('session_closed');
        }
        try {
            $this->csrfTokens->assertRequestScope();
        } catch (\Throwable) {
            throw new WorkingStateException('admission_required');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new WorkingStateException('admission_required');
        }
        return $generation;
    }

    /** @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, locale: string} */
    private function currentState(): array
    {
        $session = $_SESSION;
        if (!is_array($session)) {
            throw new WorkingStateException('invalid_state');
        }
        foreach (array_keys($session) as $key) {
            if (!is_string($key) || !in_array($key, self::TOP_LEVEL_KEYS, true)) {
                throw new WorkingStateException('invalid_state');
            }
        }
        foreach (['created_at', 'last_activity'] as $timestamp) {
            if (!array_key_exists($timestamp, $session) || !is_int($session[$timestamp])) {
                throw new WorkingStateException('invalid_state');
            }
        }
        if (array_key_exists('csrf_token', $session)
            && (!is_string($session['csrf_token']) || preg_match('/^[0-9a-f]{64}$/D', $session['csrf_token']) !== 1)
        ) {
            throw new WorkingStateException('invalid_state');
        }
        if (array_key_exists('locale', $session)
            && (!is_string($session['locale']) || !in_array($session['locale'], ['de-DE', 'en-GB'], true))
        ) {
            throw new WorkingStateException('invalid_state');
        }

        $empty = [
            'revision' => 0,
            'mode' => null,
            'snapshot' => null,
            'snapshot_json' => null,
            'locale' => $this->locales->locale(),
        ];
        if (!array_key_exists('working_state', $session)) {
            return $empty;
        }
        $working = $session['working_state'];
        if (!is_array($working)) {
            throw new WorkingStateException('invalid_state');
        }
        $keys = array_keys($working);
        sort($keys);
        $expectedKeys = self::WORKING_KEYS;
        sort($expectedKeys);
        if ($keys !== $expectedKeys) {
            throw new WorkingStateException('invalid_state');
        }
        $revision = $working['revision'];
        if (!is_int($revision) || $revision < 1 || $revision > WorkingStateRevision::MAX) {
            throw new WorkingStateException('invalid_state');
        }
        $mode = $working['mode'];
        if (!is_string($mode) || !in_array($mode, ['quick', 'expert'], true)) {
            throw new WorkingStateException('invalid_state');
        }
        $json = $working['snapshot_json'];
        if ($json !== null && !is_string($json)) {
            throw new WorkingStateException('invalid_state');
        }
        $snapshot = null;
        if (is_string($json)) {
            $decoded = $this->codec->decode($json);
            $snapshot = $decoded['snapshot'];
            $json = $decoded['json'];
        }
        return [
            'revision' => $revision,
            'mode' => $mode,
            'snapshot' => $snapshot,
            'snapshot_json' => $json,
            'locale' => $this->locales->locale(),
        ];
    }

    /** @param array{revision: int} $current */
    private function assertRevisionMatch(array $current, int $expected): void
    {
        if ($current['revision'] !== $expected) {
            throw new WorkingStateException('revision_conflict');
        }
    }

    /**
     * @param array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, locale: string} $state
     * @return array{revision: int, mode: ?string, snapshot: ?InputSnapshot, snapshot_json: ?string, client_sequence: int, locale: string, commit: string}
     */
    private function result(array $state, int $sequence, string $commit): array
    {
        return [
            'revision' => $state['revision'],
            'mode' => $state['mode'],
            'snapshot' => $state['snapshot'],
            'snapshot_json' => $state['snapshot_json'],
            'client_sequence' => $sequence,
            'locale' => $state['locale'],
            'commit' => $commit,
        ];
    }

    private function close(object $generation): void
    {
        if (isset($this->closedGenerations[$generation])) {
            throw new WorkingStateException('session_closed');
        }
        // Mark before the attempt so failure can never be retried in this
        // generation, even if native state remains uncertain. WeakMap keys do
        // not retain obsolete generations or require an unbounded history.
        $this->closedGenerations[$generation] = true;

        // Revoke Task 1 admission BEFORE every close attempt. The boundary's
        // own finally remains idempotent; no token can be issued after this.
        $this->csrfTokens->exitRequestScope();
        $diagnostics = 0;
        set_error_handler(static function (int $errno) use (&$diagnostics): bool {
            // Count only the level; never retain or reflect raw warning text.
            $diagnostics++;
            return true;
        });
        try {
            try {
                $closed = $this->closePort->close();
            } catch (\Throwable) {
                $closed = false;
            }
        } finally {
            restore_error_handler();
        }

        // Native close serializes the WHOLE admitted session, including Task
        // 1 activity/CSRF/locale changes, not only working_state bytes.
        if ($diagnostics > 0) {
            throw new WorkingStateException('close_warning', 'UNKNOWN');
        }
        if (!$closed || session_status() !== PHP_SESSION_NONE) {
            throw new WorkingStateException('close_failed', 'UNKNOWN');
        }
    }
}
