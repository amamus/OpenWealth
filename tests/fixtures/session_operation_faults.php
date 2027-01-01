<?php
declare(strict_types=1);

/**
 * Portable, test-only operation-boundary fault injection for native session
 * filesystem calls. Load with PHP's auto_prepend_file and select one fault or
 * a comma-separated fault set with OW_SESSION_FAULT. Production code has no
 * test-flag branch; these namespaced functions intercept unqualified calls.
 * No macOS-specific flag, permission-bit assumption, or external tool is used.
 */

namespace OpenWealth\Infrastructure\Session {
    function ow_session_record_event(string $event): void
    {
        $GLOBALS['OW_SESSION_EVENTS'] ??= [];
        $GLOBALS['OW_SESSION_EVENTS'][] = $event;
    }

    function ow_session_event_count(string $event): int
    {
        $events = $GLOBALS['OW_SESSION_EVENTS'] ?? [];
        return is_array($events) ? count(array_keys($events, $event, true)) : 0;
    }

    function ow_session_events(): array
    {
        $events = $GLOBALS['OW_SESSION_EVENTS'] ?? [];
        return is_array($events) ? array_values($events) : [];
    }

    function ow_session_fault(string $operation): bool
    {
        $selected = getenv('OW_SESSION_FAULT');
        if (!is_string($selected) || $selected === '') {
            return false;
        }
        return in_array($operation, explode(',', $selected), true);
    }

    function ow_session_fault_once(string $operation): bool
    {
        if (!ow_session_fault($operation)) {
            return false;
        }
        $key = 'OW_SESSION_FAULT_FIRED_' . $operation;
        if (!empty($GLOBALS[$key])) {
            return false;
        }
        $GLOBALS[$key] = true;
        return true;
    }

    function ow_session_operation_count(string $operation): int
    {
        $GLOBALS['OW_SESSION_OPERATION_COUNTS'] ??= [];
        $GLOBALS['OW_SESSION_OPERATION_COUNTS'][$operation] = ($GLOBALS['OW_SESSION_OPERATION_COUNTS'][$operation] ?? 0) + 1;
        return $GLOBALS['OW_SESSION_OPERATION_COUNTS'][$operation];
    }

    function ow_session_probe_mutation(): void
    {
        $value = getenv('OW_SESSION_PROBE_MUTATION');
        if (is_string($value) && $value !== '' && \session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['probe_mutation'] = $value;
        }
    }

    function ow_session_handle_has_prefix(mixed $handle, string $prefix): bool
    {
        if (!is_resource($handle)) {
            return false;
        }
        $meta = \stream_get_meta_data($handle);
        $uri = $meta['uri'] ?? '';
        return is_string($uri) && str_starts_with(\basename($uri), $prefix);
    }

    function stat(string $filename): array|false
    {
        if (ow_session_fault('stat')) {
            return false;
        }
        if (ow_session_fault('post_start_stat') && \session_status() === PHP_SESSION_ACTIVE) {
            ow_session_probe_mutation();
            return false;
        }
        return \stat($filename);
    }

    function hash_file(string $algorithm, string $filename): string|false
    {
        if (ow_session_fault('hash_file') || ow_session_fault('rollback_hash')) {
            return false;
        }
        if (ow_session_fault('post_start_hash') && \session_status() === PHP_SESSION_ACTIVE) {
            ow_session_probe_mutation();
            return false;
        }
        return \hash_file($algorithm, $filename);
    }

    function is_file(string $filename): bool
    {
        if (ow_session_fault('is_file')) {
            return false;
        }
        if (ow_session_fault('post_start_is_file') && \session_status() === PHP_SESSION_ACTIVE) {
            ow_session_probe_mutation();
            return false;
        }
        return \is_file($filename);
    }

    function file_get_contents(string $filename, bool $use_include_path = false, $context = null, int $offset = 0, ?int $length = null): string|false
    {
        ow_session_record_event('absence_read');
        if (ow_session_fault('post_unlink_absence_prefix')) {
            \fopen($filename, 'r');
            return false;
        }
        if (ow_session_fault('post_unlink_absence_notice')) {
            \trigger_error('file_get_contents(): Failed to open stream: No such file or directory', E_USER_NOTICE);
            return false;
        }
        if (ow_session_fault('post_unlink_absence_other_path')) {
            return \file_get_contents($filename . '.other', $use_include_path, $context, $offset, $length);
        }
        if (ow_session_fault('post_unlink_absence_exception')) {
            throw new \RuntimeException('test-only absence-read exception');
        }
        if (ow_session_fault('post_unlink_absence_multiple')) {
            \trigger_error('first test warning', E_USER_WARNING);
            \trigger_error('second test warning', E_USER_WARNING);
            return false;
        }
        if (ow_session_fault('post_unlink_absence_localized')) {
            \trigger_error('localized absence reason', E_USER_WARNING);
            return false;
        }
        if (ow_session_fault('post_unlink_absence_read')) {
            return false;
        }
        return \file_get_contents($filename, $use_include_path, $context, $offset, $length);
    }

    function filemtime(string $filename): int|false
    {
        if (ow_session_fault('filemtime')) {
            return false;
        }
        return \filemtime($filename);
    }

    function fopen(string $filename, string $mode): mixed
    {
        $base = \basename($filename);
        $lockOpenCount = 0;
        if ($base === '.cleanup.lock') {
            $GLOBALS['OW_SESSION_LOCK_OPEN_COUNT'] = ($GLOBALS['OW_SESSION_LOCK_OPEN_COUNT'] ?? 0) + 1;
            $lockOpenCount = $GLOBALS['OW_SESSION_LOCK_OPEN_COUNT'];
        }
        if (ow_session_fault('open')
            || (ow_session_fault('lock_open') && $base === '.cleanup.lock')
            || ($base === '.cleanup.lock' && $lockOpenCount === 2 && ow_session_fault('rollback_lock_open'))
            || (ow_session_fault('cleanup_open') && str_starts_with($base, 'sess_'))
        ) {
            return false;
        }
        return \fopen($filename, $mode);
    }

    function unlink(string $filename): bool
    {
        ow_session_record_event('unlink');
        if (ow_session_fault('unlink')
            || ow_session_fault('cleanup_unlink')
            || ow_session_fault('rollback_unlink')
        ) {
            return false;
        }
        return \unlink($filename);
    }

    function flock(mixed $handle, int $operation): bool
    {
        if (($operation & LOCK_EX) === LOCK_EX && ow_session_handle_has_prefix($handle, '.cleanup.lock')
            && ow_session_fault('lock_flock_exception')
        ) {
            throw new \RuntimeException('test-only coordination lock exception');
        }
        if (ow_session_fault('flock')) {
            return false;
        }
        if ($operation === LOCK_UN && ow_session_handle_has_prefix($handle, '.cleanup.lock')
            && ow_session_fault_once('boundary_unlock')
        ) {
            ow_session_probe_mutation();
            return false;
        }
        if ($operation === LOCK_UN && (
            ow_session_fault('unlock')
            || (ow_session_fault('cleanup_unlock') && ow_session_handle_has_prefix($handle, 'sess_'))
            || (ow_session_fault('lock_unlock') && ow_session_handle_has_prefix($handle, '.cleanup.lock'))
        )) {
            return false;
        }
        return \flock($handle, $operation);
    }

    function fclose(mixed $handle): bool
    {
        $isCoordinationLock = ow_session_handle_has_prefix($handle, '.cleanup.lock');
        $closeCount = 0;
        if ($isCoordinationLock) {
            $GLOBALS['OW_SESSION_LOCK_CLOSE_COUNT'] = ($GLOBALS['OW_SESSION_LOCK_CLOSE_COUNT'] ?? 0) + 1;
            $closeCount = $GLOBALS['OW_SESSION_LOCK_CLOSE_COUNT'];
        }
        if ($isCoordinationLock && ow_session_fault_once('boundary_close')) {
            ow_session_probe_mutation();
            return false;
        }
        if ($isCoordinationLock && $closeCount === 2 && ow_session_fault('rollback_lock_close')) {
            return false;
        }
        if (ow_session_fault('close')
            || (ow_session_fault('cleanup_close') && ow_session_handle_has_prefix($handle, 'sess_'))
            || ($isCoordinationLock && ow_session_fault('lock_close'))
        ) {
            return false;
        }
        return \fclose($handle);
    }

    function chmod(string $filename, int $permissions): bool
    {
        if (ow_session_fault('chmod')
            || (ow_session_fault('lock_chmod') && \basename($filename) === '.cleanup.lock')
        ) {
            return false;
        }
        return \chmod($filename, $permissions);
    }

    function realpath(string $path): string|false
    {
        $count = ow_session_operation_count('realpath');
        if (ow_session_fault('realpath') || ($count === 3 && ow_session_fault('request_realpath'))) {
            return false;
        }
        return \realpath($path);
    }

    function is_link(string $filename): bool
    {
        if (ow_session_fault('is_link')) {
            return false;
        }
        return \is_link($filename);
    }

    function is_dir(string $filename): bool
    {
        $count = ow_session_operation_count('is_dir');
        if (ow_session_fault('is_dir') || ($count === 2 && ow_session_fault('request_is_dir'))) {
            return false;
        }
        return \is_dir($filename);
    }

    function fileperms(string $filename): int|false
    {
        $count = ow_session_operation_count('fileperms');
        if (ow_session_fault('fileperms') || ($count === 2 && ow_session_fault('request_fileperms'))) {
            return false;
        }
        return \fileperms($filename);
    }

    function fileowner(string $filename): int|false
    {
        $count = ow_session_operation_count('fileowner');
        if (ow_session_fault('fileowner') || ($count === 2 && ow_session_fault('request_fileowner'))) {
            return false;
        }
        return \fileowner($filename);
    }

    function is_writable(string $filename): bool
    {
        $count = ow_session_operation_count('is_writable');
        if (ow_session_fault('is_writable') || ($count === 2 && ow_session_fault('request_is_writable'))) {
            return false;
        }
        return \is_writable($filename);
    }

    function ini_set(string $key, string $value): string|false
    {
        if (ow_session_fault('ini_set')) {
            return false;
        }
        return \ini_set($key, $value);
    }

    function ini_get(string $key): string|false
    {
        $count = ow_session_operation_count('ini_get');
        if (ow_session_fault('ini_get') || ($count === 2 && ow_session_fault('request_ini_get'))) {
            return false;
        }
        return \ini_get($key);
    }

    function session_start(): bool
    {
        ow_session_record_event('session_start');
        if (ow_session_fault('session_start')) {
            return false;
        }
        return \session_start();
    }

    function session_abort(): bool
    {
        ow_session_record_event('session_abort');
        if (ow_session_fault('rollback_abort') || ow_session_fault('rollback_close')) {
            return false;
        }
        return \session_abort();
    }

    function session_destroy(): bool
    {
        ow_session_record_event('session_destroy');
        if (ow_session_fault('rollback_destroy')) {
            return false;
        }
        return \session_destroy();
    }

    function setcookie(...$arguments): bool
    {
        $value = $arguments[1] ?? '';
        $options = $arguments[2] ?? 0;
        $expires = is_array($options) ? ($options['expires'] ?? 0) : $options;
        if ($value === '' && is_int($expires) && $expires > 0 && $expires < \time()) {
            ow_session_record_event('cookie_expire');
        }
        if (ow_session_fault('cookie_expire')) {
            return false;
        }
        return \setcookie(...$arguments);
    }
}

namespace OpenWealth\Http\Middleware {
    function session_destroy(): bool
    {
        \OpenWealth\Infrastructure\Session\ow_session_record_event('session_destroy');
        if (\OpenWealth\Infrastructure\Session\ow_session_fault('rollback_destroy')) {
            return false;
        }
        return \session_destroy();
    }

    function session_regenerate_id(bool $delete_old_session = false): bool
    {
        \OpenWealth\Infrastructure\Session\ow_session_record_event('session_regenerate_id');
        if (\OpenWealth\Infrastructure\Session\ow_session_fault('expiry_regenerate')) {
            \OpenWealth\Infrastructure\Session\ow_session_probe_mutation();
            return false;
        }
        return \session_regenerate_id($delete_old_session);
    }

    function session_write_close(): bool
    {
        \OpenWealth\Infrastructure\Session\ow_session_record_event('session_write_close');
        if (\OpenWealth\Infrastructure\Session\ow_session_fault('rollback_write_close')) {
            return false;
        }
        return \session_write_close();
    }

    function setcookie(...$arguments): bool
    {
        $value = $arguments[1] ?? '';
        $options = $arguments[2] ?? 0;
        $expires = is_array($options) ? ($options['expires'] ?? 0) : $options;
        if ($value === '' && is_int($expires) && $expires > 0 && $expires < \time()) {
            \OpenWealth\Infrastructure\Session\ow_session_record_event('cookie_expire');
        }
        if (\OpenWealth\Infrastructure\Session\ow_session_fault('cookie_expire')) {
            return false;
        }
        return \setcookie(...$arguments);
    }
}
