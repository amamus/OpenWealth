<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Classification-aware, preservation-first rollback for a native files
 * session after a post-start boundary failure (ADR-0015).
 *
 * Presented identity is captured after coordination acquisition but BEFORE
 * cleanup/apply/start. Actual post-start ID, file dev/inode/hash, cookie
 * parameters and original $_SESSION are captured before release, expiry or
 * controller mutation. RESUMED and UNCERTAIN never destroy, unlink, expire a
 * cookie or regenerate an ID: checked session_abort() discards request-local
 * changes. PRESERVED is reported only when the original ID/dev/inode/hash is
 * re-verified. UNCERTAIN always remains UNKNOWN.
 *
 * PROVEN NEW relies on the configured strict native files handler and the
 * cooperating coordination lock: no presented ID, or an absent presented file
 * followed by a different native ID. Arbitrary external mutation is outside
 * the threat model. New-file deletion requires checked abort, a valid single-
 * attempt coordination lock and identity/dev/inode/hash verification BEFORE
 * any cookie/file mutation, newly issued cookie expiry only, checked unlink
 * and absence, and checked lock release. FAILED means a native operation returned false;
 * UNKNOWN means identity/lock/final state could not be proven. Automatic
 * shutdown is never counted as rollback success.
 *
 * PHP 8.3 and real-SAPI session_abort/cookie behavior remain verification
 * gates. The abort reserve is an accounting convention, not hardware proof.
 */
final class SessionRollback
{
    public const CLASS_NEW = 'NEW';
    public const CLASS_RESUMED = 'RESUMED';
    public const CLASS_UNCERTAIN = 'UNCERTAIN';

    public const STATUS_PRESERVED = 'PRESERVED';
    public const STATUS_ROLLED_BACK = 'ROLLED_BACK';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_UNKNOWN = 'UNKNOWN';

    /** @return array<string, mixed> */
    public function capturePresented(SessionConfig $config, SessionOperationBudget $budget): array
    {
        $this->accountIdentity($budget, 'session_id');
        $presented = session_id();
        $this->accountIdentity($budget, 'session_name');
        $cookieName = session_name();
        if ($presented === '' && array_key_exists($cookieName, $_COOKIE)) {
            $presented = $_COOKIE[$cookieName];
        }
        if (!is_string($presented)) {
            return ['state' => 'UNCERTAIN', 'id' => null, 'file' => null];
        }
        if ($presented === '') {
            return ['state' => 'NONE', 'id' => null, 'file' => null];
        }
        if (!$this->validId($presented)) {
            return ['state' => 'UNCERTAIN', 'id' => null, 'file' => null];
        }

        $file = rtrim($config->storagePath(), '/\\') . '/sess_' . $presented;
        $this->accountIdentity($budget, 'is_file');
        if (!@is_file($file)) {
            // A missing presented file is expected for a stale cookie. It is
            // not PROVEN NEW unless native strict mode issues a different ID.
            return ['state' => 'ABSENT', 'id' => $presented, 'file' => $file];
        }

        $this->accountIdentity($budget, 'clearstatcache');
        clearstatcache(true, $file);
        $this->accountIdentity($budget, 'stat');
        $stat = @stat($file);
        if (!$this->isRegularIdentity($stat)) {
            throw SessionOperationException::io('stat');
        }
        $this->accountIdentity($budget, 'hash_file');
        $hash = @hash_file('sha256', $file);
        if (!is_string($hash)) {
            throw SessionOperationException::io('hash_file');
        }
        return [
            'state' => 'EXISTS',
            'id' => $presented,
            'file' => $file,
            'dev' => $stat['dev'],
            'ino' => $stat['ino'],
            'hash' => $hash,
        ];
    }

    /** @return array<string, mixed> */
    public function captureStarted(SessionConfig $config, SessionOperationBudget $budget): array
    {
        $started = [
            'complete' => false,
            'reason' => null,
            'id' => null,
            'file' => null,
            'dev' => null,
            'ino' => null,
            'hash' => null,
            'cookie_name' => null,
            'cookie_params' => null,
            'original_data' => $_SESSION ?? [],
        ];

        $this->accountIdentity($budget, 'session_status');
        $status = session_status();
        $this->accountIdentity($budget, 'session_id');
        $id = session_id();
        $this->accountIdentity($budget, 'session_name');
        $cookieName = session_name();
        $this->accountIdentity($budget, 'session_get_cookie_params');
        $cookieParams = session_get_cookie_params();
        $started['id'] = is_string($id) ? $id : null;
        $started['cookie_name'] = $cookieName;
        $started['cookie_params'] = $cookieParams;
        if ($status !== PHP_SESSION_ACTIVE || !is_string($id) || !$this->validId($id)) {
            $started['reason'] = 'session_start';
            return $started;
        }

        $file = rtrim($config->storagePath(), '/\\') . '/sess_' . $id;
        $started['file'] = $file;
        $this->accountIdentity($budget, 'clearstatcache');
        clearstatcache(true, $file);
        $this->accountIdentity($budget, 'stat');
        $stat = @stat($file);
        if (!$this->isRegularIdentity($stat)) {
            $started['reason'] = 'io_stat';
            return $started;
        }
        $started['dev'] = $stat['dev'];
        $started['ino'] = $stat['ino'];
        $this->accountIdentity($budget, 'hash_file');
        $hash = @hash_file('sha256', $file);
        if (!is_string($hash)) {
            $started['reason'] = 'io_hash_file';
            return $started;
        }

        $started['hash'] = $hash;
        $started['complete'] = true;
        return $started;
    }

    /**
     * @param array<string, mixed> $presented
     * @param array<string, mixed> $started
     */
    public function classify(array $presented, array $started): string
    {
        if (($started['complete'] ?? false) !== true) {
            return self::CLASS_UNCERTAIN;
        }
        $startedId = $started['id'] ?? null;
        if (!is_string($startedId) || !$this->validId($startedId)) {
            return self::CLASS_UNCERTAIN;
        }

        $state = $presented['state'] ?? 'UNCERTAIN';
        $presentedId = $presented['id'] ?? null;
        if ($state === 'EXISTS' && is_string($presentedId)
            && hash_equals($presentedId, $startedId)
            && ($presented['dev'] ?? null) === ($started['dev'] ?? null)
            && ($presented['ino'] ?? null) === ($started['ino'] ?? null)
        ) {
            return self::CLASS_RESUMED;
        }
        if ($state === 'NONE') {
            return self::CLASS_NEW;
        }
        if ($state === 'ABSENT' && is_string($presentedId) && !hash_equals($presentedId, $startedId)) {
            return self::CLASS_NEW;
        }
        return self::CLASS_UNCERTAIN;
    }

    /**
     * @param array<string, mixed> $presented
     * @param array<string, mixed> $started
     * @return array{status: string, reason: ?string, reasons: list<string>, classification: string}
     */
    public function rollback(
        SessionConfig $config,
        SessionOperationBudget $budget,
        string $classification,
        array $presented,
        array $started,
    ): array {
        if (!in_array($classification, [self::CLASS_NEW, self::CLASS_RESUMED], true)) {
            $classification = self::CLASS_UNCERTAIN;
        }
        try {
            return $this->doRollback($config, $budget, $classification, $presented, $started);
        } catch (SessionOperationException $e) {
            $this->restoreRequestLocalState($classification, $started);
            return $this->result(self::STATUS_FAILED, $e->reason(), [$e->reason()], $classification);
        } catch (\Throwable) {
            $this->restoreRequestLocalState($classification, $started);
            return $this->result(self::STATUS_UNKNOWN, 'rollback', ['rollback'], $classification);
        }
    }

    /**
     * @param array<string, mixed> $presented
     * @param array<string, mixed> $started
     * @return array{status: string, reason: ?string, reasons: list<string>, classification: string}
     */
    private function doRollback(
        SessionConfig $config,
        SessionOperationBudget $budget,
        string $classification,
        array $presented,
        array $started,
    ): array {
        $this->accountRollback($budget, 'session_abort_reserve');
        if (!function_exists('session_abort')) {
            $this->restoreRequestLocalState($classification, $started);
            return $this->result(self::STATUS_FAILED, 'session_abort_unsupported', ['session_abort_unsupported'], $classification);
        }
        try {
            $aborted = session_abort();
        } catch (\Throwable) {
            $aborted = false;
        }
        if (!$aborted) {
            // The response is already FAILED. Restoring the captured original
            // in memory prevents teardown/last-resort shutdown from writing
            // the request-local probe back; shutdown is not counted as success.
            $this->restoreRequestLocalState($classification, $started);
            return $this->result(self::STATUS_FAILED, 'session_abort', ['session_abort'], $classification);
        }

        $this->accountIdentity($budget, 'session_status');
        if (session_status() !== PHP_SESSION_NONE) {
            $this->restoreRequestLocalState($classification, $started);
            return $this->result(self::STATUS_FAILED, 'session_close', ['session_close'], $classification);
        }
        $this->restoreRequestLocalState($classification, $started);

        if ($classification === self::CLASS_NEW) {
            return $this->rollbackNew($config, $budget, $started);
        }
        if ($classification !== self::CLASS_RESUMED || ($started['complete'] ?? false) !== true) {
            return $this->result(self::STATUS_UNKNOWN, 'identity', ['identity'], $classification);
        }
        if (!$this->verifyStartedIdentity($budget, $started)) {
            return $this->result(self::STATUS_UNKNOWN, 'identity', ['identity'], $classification);
        }
        return $this->result(self::STATUS_PRESERVED, null, [], $classification);
    }

    /**
     * @param array<string, mixed> $started
     * @return array{status: string, reason: ?string, reasons: list<string>, classification: string}
     */
    private function rollbackNew(SessionConfig $config, SessionOperationBudget $budget, array $started): array
    {
        $failures = [];
        $unknown = [];

        // Acquire and verify BEFORE any cookie/file mutation. A single
        // pre-reserved attempt bounds rollback work. Failure to verify this
        // lock or the identity forbids both cookie expiry and unlink.
        $acquisition = SessionCleanupLock::acquire(
            $config->storagePath(),
            $budget,
            SessionOperationBudget::PACKAGE_ROLLBACK_LOCK,
            true,
            true
        );
        $lock = $acquisition['handle'];
        if (!is_resource($lock)) {
            $unknown[] = (string)($acquisition['reason'] ?? 'lock');
            return $this->combinedResult($failures, $unknown, self::CLASS_NEW);
        }

        $absent = false;
        if (!$this->verifyStartedIdentity($budget, $started)) {
            $unknown[] = 'identity';
        } else {
            $cookieName = $started['cookie_name'] ?? null;
            $cookieParams = $started['cookie_params'] ?? null;
            if (!is_string($cookieName) || $cookieName === '' || !is_array($cookieParams)) {
                $unknown[] = 'identity';
            } else {
                $this->accountRollback($budget, 'headers_sent');
                if (headers_sent()) {
                    $failures[] = 'cookie';
                } else {
                    $this->accountRollback($budget, 'setcookie');
                    $expired = @setcookie($cookieName, '', [
                        'expires' => time() - 42000,
                        'path' => (string)($cookieParams['path'] ?? '/'),
                        'domain' => (string)($cookieParams['domain'] ?? ''),
                        'secure' => (bool)($cookieParams['secure'] ?? true),
                        'httponly' => (bool)($cookieParams['httponly'] ?? true),
                        'samesite' => (string)($cookieParams['samesite'] ?? 'Strict'),
                    ]);
                    if (!$expired) {
                        $failures[] = 'cookie';
                    }
                }
            }

            // Cookie handling does not mutate the file, so the identity proof
            // above remains valid immediately before this checked unlink.
            $file = $started['file'];
            $this->accountRollback($budget, 'unlink');
            try {
                $deleted = @unlink($file);
            } catch (\Throwable) {
                $deleted = false;
            }
            if (!$deleted) {
                $failures[] = 'io_unlink';
            } else {
                $absence = $this->absenceStatus($budget, $file);
                if ($absence === true) {
                    $absent = true;
                } else {
                    $unknown[] = 'identity';
                }
            }
        }

        $release = SessionCleanupLock::release(
            $lock,
            $budget,
            SessionOperationBudget::PACKAGE_ROLLBACK_LOCK,
            true
        );
        foreach ($release['reasons'] as $reason) {
            $failures[] = $reason;
        }
        if ($failures === [] && $unknown === [] && $absent) {
            return $this->result(self::STATUS_ROLLED_BACK, null, [], self::CLASS_NEW);
        }
        return $this->combinedResult($failures, $unknown, self::CLASS_NEW);
    }

    /**
     * Return true only for proven absence, false for a readable remaining file,
     * and null for every indeterminate outcome. A bounded read distinguishes an
     * explicit no-such-file/not-directory failure from silent or unexpected
     * errors. Only one native E_WARNING with an exact operation/reason match
     * and a matching file_get_contents call frame can prove absence. Warning
     * text/trace args stay inside this scoped handler and are never logged or
     * emitted; unrecognized/localized reasons fail closed.
     */
    private function absenceStatus(SessionOperationBudget $budget, string $file): ?bool
    {
        $this->accountIdentity($budget, 'file_get_contents');
        $warnings = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
            $warnings[] = [
                'errno' => $errno,
                'message' => $errstr,
                'trace' => debug_backtrace(),
            ];
            return true;
        });
        try {
            $contents = file_get_contents($file, false, null, 0, 1);
        } catch (\Throwable) {
            return null;
        } finally {
            restore_error_handler();
        }

        if (is_string($contents)) {
            return false;
        }
        if (count($warnings) !== 1 || !$this->isAbsenceWarning($warnings[0], $file)) {
            return null;
        }
        return true;
    }

    /** @param array<string, mixed> $warning */
    private function isAbsenceWarning(array $warning, string $file): bool
    {
        if (($warning['errno'] ?? null) !== E_WARNING) {
            return false;
        }
        $message = $warning['message'] ?? null;
        if (!is_string($message)) {
            return false;
        }
        $pattern = '/\Afile_get_contents\((?:' . preg_quote($file, '/') . ')?\): Failed to open stream: (?:No such file or directory|Not a directory)\z/';
        if (preg_match($pattern, $message) !== 1) {
            return false;
        }

        // Some PHP versions omit the path from warning text. Verify the actual
        // call frame and argument as well; unavailable arguments fail closed.
        $trace = $warning['trace'] ?? null;
        if (!is_array($trace)) {
            return false;
        }
        foreach ($trace as $frame) {
            if (!is_array($frame) || ($frame['function'] ?? null) !== 'file_get_contents') {
                continue;
            }
            $arguments = $frame['args'] ?? null;
            if (is_array($arguments) && ($arguments[0] ?? null) === $file) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $started */
    private function verifyStartedIdentity(SessionOperationBudget $budget, array $started): bool
    {
        $id = $started['id'] ?? null;
        $file = $started['file'] ?? null;
        $hash = $started['hash'] ?? null;
        if (!is_string($id) || !is_string($file) || !is_string($hash)) {
            return false;
        }

        $this->accountIdentity($budget, 'session_id');
        $currentId = session_id();
        if (!is_string($currentId) || !hash_equals($id, $currentId)) {
            return false;
        }
        $this->accountIdentity($budget, 'is_file');
        if (!@is_file($file)) {
            return false;
        }
        $this->accountIdentity($budget, 'clearstatcache');
        clearstatcache(true, $file);
        $this->accountIdentity($budget, 'stat');
        $stat = @stat($file);
        if (!$this->isRegularIdentity($stat)
            || $stat['dev'] !== ($started['dev'] ?? null)
            || $stat['ino'] !== ($started['ino'] ?? null)
        ) {
            return false;
        }
        $this->accountIdentity($budget, 'hash_file');
        $currentHash = @hash_file('sha256', $file);
        return is_string($currentHash) && hash_equals($hash, $currentHash);
    }

    /**
     * @param list<string> $failures
     * @param list<string> $unknown
     * @return array{status: string, reason: ?string, reasons: list<string>, classification: string}
     */
    private function combinedResult(array $failures, array $unknown, string $classification): array
    {
        $reasons = array_values(array_unique(array_merge($failures, $unknown)));
        if ($failures !== []) {
            return $this->result(self::STATUS_FAILED, $failures[0], $reasons, $classification);
        }
        if ($unknown !== []) {
            return $this->result(self::STATUS_UNKNOWN, $unknown[0], $reasons, $classification);
        }
        return $this->result(self::STATUS_UNKNOWN, 'identity', ['identity'], $classification);
    }

    /**
     * @param list<string> $reasons
     * @return array{status: string, reason: ?string, reasons: list<string>, classification: string}
     */
    private function result(string $status, ?string $reason, array $reasons, string $classification): array
    {
        return [
            'status' => $status,
            'reason' => $reason,
            'reasons' => array_values(array_unique($reasons)),
            'classification' => $classification,
        ];
    }

    /** @param array<string, mixed> $started */
    private function restoreRequestLocalState(string $classification, array $started): void
    {
        if ($classification === self::CLASS_NEW) {
            $_SESSION = [];
            return;
        }
        $original = $started['original_data'] ?? null;
        if (is_array($original)) {
            $_SESSION = $original;
        }
    }

    private function validId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9,-]{1,128}$/D', $id) === 1;
    }

    /** @param array<string, mixed>|false $stat */
    private function isRegularIdentity(array|false $stat): bool
    {
        return is_array($stat)
            && isset($stat['mode'], $stat['dev'], $stat['ino'])
            && is_int($stat['mode'])
            && is_int($stat['dev'])
            && is_int($stat['ino'])
            && ($stat['mode'] & 0170000) === 0100000;
    }

    private function accountIdentity(SessionOperationBudget $budget, string $operation): void
    {
        if (!$budget->consumeReserved(SessionOperationBudget::PACKAGE_IDENTITY, $operation)) {
            throw SessionOperationException::budget();
        }
    }

    private function accountRollback(SessionOperationBudget $budget, string $operation): void
    {
        if (!$budget->consumeReserved(SessionOperationBudget::PACKAGE_ROLLBACK, $operation)) {
            throw SessionOperationException::budget();
        }
    }
}
