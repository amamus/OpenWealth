<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/**
 * Native PHP session configuration with fail-closed validation (M2 Task 1,
 * decision D-M2.4: short-lived private PHP session files outside public/,
 * strict cookie-only sessions, Secure/HttpOnly/SameSite cookies, idle and
 * absolute expiry, bounded cleanup).
 *
 * fromArray() validates all scalar values and throws InvalidArgumentException
 * on anything invalid. Cookie invariants are strict and have NO weakened
 * exception: Secure, HttpOnly and SameSite=Strict are required unconditionally
 * (no development exception has been owner-approved). apply() re-validates the
 * storage location and throws RuntimeException BEFORE session_start() when the
 * configuration is unsafe: missing, not a directory, symlinked (final component
 * or parent), not owned by the runtime user, not exactly mode 0700, not
 * writable, inside the public web root, or when the native save handler is not
 * the files handler. Every required ini setting is applied through
 * applyIniSetting(), which checks the ini_set() result and reads the effective
 * value back; any failure or mismatch throws before session_start() (fail
 * closed on host-locked or refused settings). Native GC is disabled because
 * cleanup is application-owned and deterministic. There is no silent fallback
 * to any other location.
 *
 * Admitted online/CLI callers pass ONE shared SessionOperationBudget. Tasks 4/8
 * MUST NOT call apply(null) for admitted flows; the null compatibility path is
 * only for isolated legacy tests. apply($budget) spends the pre-reserved
 * apply_start package (revalidation, ini read-back and conservative native start
 * reserve); operationBudget() defaults to 166 fixed
 * online units + cleanup_batch × 16, or the optional same-C override
 * (ADR-0014/0015). The increase reserves identity and maximum rollback work.
 * Composition-only validation without a budget remains the pre-admission prefix.
 *
 * Missing keys fall back to the documented technical defaults below; these
 * are abuse-prevention defaults, not financial-policy advice.
 */
final class SessionConfig
{
    private const DEFAULT_STORAGE_PATH = 'storage/sessions';
    private const DEFAULT_IDLE_SECONDS = 1800;
    private const DEFAULT_ABSOLUTE_SECONDS = 28800;
    private const DEFAULT_CLEANUP_BATCH = 100;
    private const REQUIRED_DIRECTORY_MODE = 0700;

    private function __construct(
        private readonly string $storagePath,
        private readonly string $publicRoot,
        private readonly int $idleSeconds,
        private readonly int $absoluteSeconds,
        private readonly int $cleanupBatch,
        private readonly int $operationBudget,
        private readonly bool $cookieSecure,
        private readonly bool $cookieHttponly,
        private readonly string $cookieSamesite,
    ) {
    }

    /**
     * @param array<string, mixed> $config full application config (uses the 'session' section)
     */
    public static function fromArray(array $config, string $projectRoot, string $publicRoot): self
    {
        $section = $config['session'] ?? [];
        if (!is_array($section)) {
            throw new \InvalidArgumentException('session config section must be an array');
        }

        $storagePath = $section['storage_path'] ?? self::DEFAULT_STORAGE_PATH;
        if (!is_string($storagePath) || trim($storagePath) === '') {
            throw new \InvalidArgumentException('session.storage_path must be a non-empty string');
        }
        $storagePath = trim($storagePath);
        if (!str_starts_with($storagePath, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $storagePath) !== 1) {
            // Relative paths resolve against the project root, never against
            // the public web root or the current working directory.
            $storagePath = rtrim($projectRoot, '/\\') . '/' . $storagePath;
        }

        $idleSeconds = self::positiveInt($section['idle_seconds'] ?? self::DEFAULT_IDLE_SECONDS, 'session.idle_seconds');
        $absoluteSeconds = self::positiveInt($section['absolute_seconds'] ?? self::DEFAULT_ABSOLUTE_SECONDS, 'session.absolute_seconds');
        if ($absoluteSeconds < $idleSeconds) {
            throw new \InvalidArgumentException('session.absolute_seconds must be >= session.idle_seconds');
        }
        $cleanupBatch = self::positiveInt($section['cleanup_batch'] ?? self::DEFAULT_CLEANUP_BATCH, 'session.cleanup_batch');
        // Fix rounds 4–5 (ADR-0014/0015): ONE end-to-end post-admission
        // budget C. The default is fixed online validation/coordination/
        // apply-start/identity/rollback reserves plus cleanup_batch × shared
        // headroom units. The override selects this same C, never a second budget.
        $fixedBudget = SessionOperationBudget::onlineFixedReserve();
        $unitsPerBatch = SessionOperationBudget::WORK_UNITS_PER_BATCH;
        if ($cleanupBatch > intdiv(PHP_INT_MAX - $fixedBudget, $unitsPerBatch)) {
            throw new \InvalidArgumentException('session.cleanup_batch is too large (end-to-end work-budget arithmetic would overflow); failing closed');
        }
        $operationBudget = $section['operation_budget'] ?? null;
        if ($operationBudget === null) {
            $operationBudget = $fixedBudget + $cleanupBatch * $unitsPerBatch;
        } else {
            $operationBudget = self::positiveInt($operationBudget, 'session.operation_budget');
        }

        $cookieSecure = $section['cookie_secure'] ?? true;
        if ($cookieSecure !== true) {
            throw new \InvalidArgumentException('session.cookie_secure must be true; weakened cookie flags are not permitted');
        }
        $cookieHttponly = $section['cookie_httponly'] ?? true;
        if ($cookieHttponly !== true) {
            throw new \InvalidArgumentException('session.cookie_httponly must be true; weakened cookie flags are not permitted');
        }

        $cookieSamesite = $section['cookie_samesite'] ?? 'Strict';
        if ($cookieSamesite !== 'Strict') {
            throw new \InvalidArgumentException('session.cookie_samesite must be Strict; weakened cookie flags are not permitted');
        }

        return new self(
            $storagePath,
            $publicRoot,
            $idleSeconds,
            $absoluteSeconds,
            $cleanupBatch,
            $operationBudget,
            $cookieSecure,
            $cookieHttponly,
            $cookieSamesite
        );
    }

    /**
     * Validate first, then initialise strict cookie-only native sessions.
     * Any unsafe configuration throws before session_start() (fail closed).
     * Admitted flows must pass the shared budget; apply(null) is legacy-test
     * compatibility only and is forbidden for Tasks 4/8 admitted flows.
     */
    public function apply(?SessionOperationBudget $budget = null): void
    {
        $package = $budget === null ? null : 'apply_start';
        $this->validateStorage($budget, $package);

        self::account($budget, 'session_status', $package);
        if (session_status() !== PHP_SESSION_NONE) {
            throw new \LogicException('SessionConfig::apply() requires that no session is active yet');
        }

        // Every required setting is applied through applyIniSetting(), which
        // checks the ini_set() result AND reads the effective value back.
        // A host that locks any of these settings (php.ini PHP_INI_SYSTEM) or
        // refuses the change (e.g. headers already sent) fails closed here,
        // before session_start(), instead of silently inheriting unsafe values.
        self::applyIniSetting('session.save_path', $this->storagePath, $budget, $package);
        self::applyIniSetting('session.use_cookies', '1', $budget, $package);
        self::applyIniSetting('session.use_only_cookies', '1', $budget, $package);
        self::applyIniSetting('session.use_strict_mode', '1', $budget, $package);
        self::applyIniSetting('session.use_trans_sid', '0', $budget, $package);
        self::applyIniSetting('session.cookie_lifetime', '0', $budget, $package);
        self::applyIniSetting('session.cookie_path', '/', $budget, $package);
        // Validated unconditionally to true/true/Strict in fromArray().
        self::applyIniSetting('session.cookie_secure', $this->cookieSecure ? '1' : '0', $budget, $package);
        self::applyIniSetting('session.cookie_httponly', $this->cookieHttponly ? '1' : '0', $budget, $package);
        self::applyIniSetting('session.cookie_samesite', $this->cookieSamesite, $budget, $package);
        // Cleanup is application-owned and deterministic, so native GC must
        // never delete files during session_start() outside the shared bound.
        self::applyIniSetting('session.gc_probability', '0', $budget, $package);
        self::applyIniSetting('session.gc_divisor', '1', $budget, $package);
        self::applyIniSetting('session.gc_maxlifetime', (string)$this->absoluteSeconds, $budget, $package);

        // The complete apply/start package was reserved before lock/cleanup
        // side effects. This conservative reserve covers native internals
        // that userland cannot itemize portably; it is not a hardware claim.
        self::account($budget, 'session_start_reserve', $package);
        if (!session_start()) {
            if ($budget !== null) {
                throw SessionOperationException::io('session_start');
            }
            throw new \RuntimeException('session_start() failed for the configured private storage');
        }
    }

    /**
     * Apply one required PHP ini setting and verify it fail-closed.
     *
     * ini_set() returns the previous value on success and false on failure
     * (host-locked setting, headers already sent, unknown key). The effective
     * value is then read back with ini_get(); any failure or mismatch throws
     * BEFORE session_start() so an inherited unsafe value can never silently
     * take effect. The PHP warning itself is suppressed (@): its text can
     * contain filesystem paths, which must never reach production output;
     * the thrown exception names only the ini key.
     *
     * Host limitation (recorded in the fix round 2 report): on PHP 8.6.1 CLI
     * the read-back is exact for every required setting, so the mismatch
     * branch is not triggerable from userland on this host; it is implemented
     * fail-closed and covered by code inspection plus the failure-branch
     * integration tests.
     */
    public static function applyIniSetting(
        string $key,
        string $value,
        ?SessionOperationBudget $budget = null,
        ?string $reservePackage = null,
    ): void {
        self::account($budget, 'ini_set', $reservePackage);
        $previous = @ini_set($key, $value);
        if ($previous === false) {
            if ($budget !== null) {
                throw SessionOperationException::io('ini_set');
            }
            throw new \RuntimeException("required PHP configuration {$key} could not be applied; failing closed before session start");
        }
        self::account($budget, 'ini_get', $reservePackage);
        $effective = ini_get($key);
        if ($effective === false) {
            if ($budget !== null) {
                throw SessionOperationException::io('ini_get');
            }
            throw new \RuntimeException("required PHP configuration {$key} could not be read back; failing closed before session start");
        }
        if ($key === 'session.save_path') {
            // Paths are compared canonically: the effective value must resolve
            // to the very directory that was validated as private storage.
            self::account($budget, 'realpath', $reservePackage);
            $expectedReal = realpath($value);
            self::account($budget, 'realpath', $reservePackage);
            $effectiveReal = realpath($effective);
            if ($expectedReal === false || $effectiveReal === false || $expectedReal !== $effectiveReal) {
                throw new \RuntimeException("required PHP configuration {$key} read back an unexpected value; failing closed before session start");
            }
            return;
        }
        if ($effective !== $value) {
            throw new \RuntimeException("required PHP configuration {$key} read back an unexpected value; failing closed before session start");
        }
    }

    public function storagePath(): string
    {
        return $this->storagePath;
    }

    public function idleSeconds(): int
    {
        return $this->idleSeconds;
    }

    public function absoluteSeconds(): int
    {
        return $this->absoluteSeconds;
    }

    /**
     * Re-validate the storage boundary WITHOUT starting a session. Composition
     * calls without a budget (the documented pre-admission prefix); admitted
     * online/CLI work passes the ONE shared budget and optional reserve package.
     */
    public function validateStorage(?SessionOperationBudget $budget = null, ?string $reservePackage = null): void
    {
        $this->assertSafeStoragePath($budget, $reservePackage);

        // The owner-approved store is the native files handler only; any other
        // handler could write session state outside the approved store.
        self::account($budget, 'ini_get', $reservePackage);
        $handler = ini_get('session.save_handler');
        if ($handler === false && $budget !== null) {
            throw SessionOperationException::io('ini_get');
        }
        if ($handler !== 'files') {
            throw new \RuntimeException('the native files session save handler is required; failing closed');
        }
    }

    /**
     * ONE end-to-end post-admission operation budget C. The default includes
     * fixed online reserves plus cleanup headroom; an optional configuration
     * override selects this same C, never a separate validation/lock budget.
     */
    public function operationBudget(): int
    {
        return $this->operationBudget;
    }

    /**
     * Deletion cap for one cleanup pass (independent of the work budget C).
     * Used by the pre-session boundary stage (SessionBoundaryMiddleware)
     * and the operator recovery CLI.
     */
    public function cleanupBatch(): int
    {
        return $this->cleanupBatch;
    }

    private function assertSafeStoragePath(?SessionOperationBudget $budget, ?string $reservePackage): void
    {
        self::account($budget, 'clearstatcache', $reservePackage);
        clearstatcache();

        self::account($budget, 'realpath', $reservePackage);
        $publicRoot = realpath($this->publicRoot);
        if ($publicRoot === false) {
            if ($budget !== null) {
                throw SessionOperationException::io('realpath');
            }
            throw new \RuntimeException('session public root cannot be verified; failing closed');
        }

        // Symlink-safe: neither the storage directory nor its parent may be a
        // symlink, so the write target cannot be redirected after validation.
        self::account($budget, 'is_link', $reservePackage);
        if (is_link($this->storagePath)) {
            throw new \RuntimeException('session storage path and its parent must not be symlinks; failing closed');
        }
        self::account($budget, 'is_link', $reservePackage);
        if (is_link(dirname($this->storagePath))) {
            throw new \RuntimeException('session storage path and its parent must not be symlinks; failing closed');
        }

        self::account($budget, 'realpath', $reservePackage);
        $storage = realpath($this->storagePath);
        if ($storage === false) {
            if ($budget !== null) {
                throw SessionOperationException::io('realpath');
            }
            throw new \RuntimeException('session storage path does not exist; failing closed (no fallback location is used)');
        }
        self::account($budget, 'is_dir', $reservePackage);
        if (!is_dir($storage)) {
            if ($budget !== null) {
                throw SessionOperationException::io('is_dir');
            }
            throw new \RuntimeException('session storage path must be a directory; failing closed');
        }
        if ($storage === $publicRoot || str_starts_with($storage, $publicRoot . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('session storage must be outside the public web root; failing closed');
        }
        self::account($budget, 'fileperms', $reservePackage);
        $perms = fileperms($storage);
        if ($perms === false && $budget !== null) {
            throw SessionOperationException::io('fileperms');
        }
        if ($perms === false || ($perms & 0777) !== self::REQUIRED_DIRECTORY_MODE) {
            throw new \RuntimeException('session storage directory mode must be exactly 0700 (owner-only); failing closed');
        }
        self::account($budget, 'runtime_uid', $reservePackage);
        $runtimeUid = function_exists('posix_getuid') ? posix_getuid() : getmyuid();
        self::account($budget, 'fileowner', $reservePackage);
        $owner = fileowner($storage);
        if ($owner === false && $budget !== null) {
            throw SessionOperationException::io('fileowner');
        }
        if ($owner !== $runtimeUid) {
            throw new \RuntimeException('session storage must be owned by the runtime user; failing closed');
        }
        self::account($budget, 'is_writable', $reservePackage);
        if (!is_writable($storage)) {
            if ($budget !== null) {
                throw SessionOperationException::io('is_writable');
            }
            throw new \RuntimeException('session storage must be writable; failing closed');
        }
    }

    private static function account(?SessionOperationBudget $budget, string $operation, ?string $reservePackage): void
    {
        if ($budget === null) {
            return;
        }
        $charged = $reservePackage === null
            ? $budget->charge($operation)
            : $budget->consumeReserved($reservePackage, $operation);
        if (!$charged) {
            throw SessionOperationException::budget();
        }
    }

    private static function positiveInt(mixed $value, string $key): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("{$key} must be a positive integer");
        }
        return $value;
    }
}
