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
 * on anything invalid. apply() re-validates the storage location and throws
 * RuntimeException BEFORE session_start() when the configuration is unsafe
 * (missing, not a directory, symlink, world-writable, unwritable, or inside
 * the public web root). There is no silent fallback to any other location.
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
    private const ALLOWED_SAMESITE = ['Strict', 'Lax', 'None'];

    private function __construct(
        private readonly string $storagePath,
        private readonly string $publicRoot,
        private readonly int $idleSeconds,
        private readonly int $absoluteSeconds,
        private readonly int $cleanupBatch,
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

        $cookieSecure = self::boolValue($section['cookie_secure'] ?? true, 'session.cookie_secure');
        $cookieHttponly = self::boolValue($section['cookie_httponly'] ?? true, 'session.cookie_httponly');

        $cookieSamesite = $section['cookie_samesite'] ?? 'Strict';
        if (!is_string($cookieSamesite) || !in_array($cookieSamesite, self::ALLOWED_SAMESITE, true)) {
            throw new \InvalidArgumentException('session.cookie_samesite must be one of: ' . implode(', ', self::ALLOWED_SAMESITE));
        }
        if ($cookieSamesite === 'None' && !$cookieSecure) {
            throw new \InvalidArgumentException('session.cookie_samesite=None requires session.cookie_secure=true');
        }

        return new self(
            $storagePath,
            $publicRoot,
            $idleSeconds,
            $absoluteSeconds,
            $cleanupBatch,
            $cookieSecure,
            $cookieHttponly,
            $cookieSamesite
        );
    }

    /**
     * Validate first, then initialise strict cookie-only native sessions.
     * Any unsafe configuration throws before session_start() (fail closed).
     */
    public function apply(): void
    {
        $this->assertSafeStoragePath();

        if (session_status() !== PHP_SESSION_NONE) {
            throw new \LogicException('SessionConfig::apply() requires that no session is active yet');
        }

        ini_set('session.save_path', $this->storagePath);
        ini_set('session.use_cookies', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_lifetime', '0');
        ini_set('session.cookie_path', '/');
        ini_set('session.cookie_secure', $this->cookieSecure ? '1' : '0');
        ini_set('session.cookie_httponly', $this->cookieHttponly ? '1' : '0');
        ini_set('session.cookie_samesite', $this->cookieSamesite);
        // Align the native garbage collector with the absolute lifetime.
        ini_set('session.gc_maxlifetime', (string)$this->absoluteSeconds);

        if (!session_start()) {
            throw new \RuntimeException('session_start() failed for the configured private storage');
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
     * Maximum expired session files examined/removed per cleanup call.
     * (Accessor beyond the minimum Task 1 contract; required by the
     * session middleware's bounded cleanup.)
     */
    public function cleanupBatch(): int
    {
        return $this->cleanupBatch;
    }

    private function assertSafeStoragePath(): void
    {
        clearstatcache();

        $publicRoot = realpath($this->publicRoot);
        if ($publicRoot === false) {
            throw new \RuntimeException('session public root cannot be verified; failing closed');
        }

        if (is_link($this->storagePath)) {
            throw new \RuntimeException('session storage path must not be a symlink; failing closed');
        }

        $storage = realpath($this->storagePath);
        if ($storage === false) {
            throw new \RuntimeException('session storage path does not exist; failing closed (no fallback location is used)');
        }
        if (!is_dir($storage)) {
            throw new \RuntimeException('session storage path must be a directory; failing closed');
        }
        if ($storage === $publicRoot || str_starts_with($storage, $publicRoot . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('session storage must be outside the public web root; failing closed');
        }
        $perms = fileperms($storage);
        if ($perms !== false && ($perms & 0002) !== 0) {
            throw new \RuntimeException('session storage must not be world-writable; failing closed');
        }
        if (!is_writable($storage)) {
            throw new \RuntimeException('session storage must be writable; failing closed');
        }
    }

    private static function positiveInt(mixed $value, string $key): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("{$key} must be a positive integer");
        }
        return $value;
    }

    private static function boolValue(mixed $value, string $key): bool
    {
        if (!is_bool($value)) {
            throw new \InvalidArgumentException("{$key} must be a boolean");
        }
        return $value;
    }
}
