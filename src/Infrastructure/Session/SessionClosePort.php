<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/** Narrow native-session close boundary; no start, reopen, handler, or file access. */
interface SessionClosePort
{
    public function close(): bool;
}
