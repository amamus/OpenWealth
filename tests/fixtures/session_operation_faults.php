<?php
declare(strict_types=1);

/**
 * Portable, test-only operation-boundary fault injection for native session
 * filesystem calls. Load with PHP's auto_prepend_file and select ONE fault
 * with OW_SESSION_FAULT. Production code has no test-flag branch; these
 * namespaced functions intercept its existing unqualified operation calls.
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
        return getenv('OW_SESSION_FAULT') === $operation;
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
        return \stat($filename);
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
        if (ow_session_fault('open')
            || (ow_session_fault('lock_open') && $base === '.cleanup.lock')
            || (ow_session_fault('cleanup_open') && str_starts_with($base, 'sess_'))
        ) {
            return false;
        }
        return \fopen($filename, $mode);
    }

    function unlink(string $filename): bool
    {
        if (ow_session_fault('unlink') || ow_session_fault('cleanup_unlink')) {
            return false;
        }
        return \unlink($filename);
    }

    function flock(mixed $handle, int $operation): bool
    {
        if (ow_session_fault('flock')) {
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
        if (ow_session_fault('close')
            || (ow_session_fault('cleanup_close') && ow_session_handle_has_prefix($handle, 'sess_'))
            || (ow_session_fault('lock_close') && ow_session_handle_has_prefix($handle, '.cleanup.lock'))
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
        if (ow_session_fault('realpath')) {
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
        if (ow_session_fault('is_dir')) {
            return false;
        }
        return \is_dir($filename);
    }

    function fileperms(string $filename): int|false
    {
        if (ow_session_fault('fileperms')) {
            return false;
        }
        return \fileperms($filename);
    }

    function fileowner(string $filename): int|false
    {
        if (ow_session_fault('fileowner')) {
            return false;
        }
        return \fileowner($filename);
    }

    function is_writable(string $filename): bool
    {
        if (ow_session_fault('is_writable')) {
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
        if (ow_session_fault('ini_get')) {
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
}
