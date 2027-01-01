<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/** The only production working-state native close adapter. */
final class NativeSessionClose implements SessionClosePort
{
    public function close(): bool
    {
        return session_write_close();
    }
}
