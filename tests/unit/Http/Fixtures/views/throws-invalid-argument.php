<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture (hardening gap 1): emits partial output, then
 * throws an InvalidArgumentException whose message carries a private canary
 * plus a path-like suffix built at runtime (no path literal is committed).
 * Only the allowlisted fixed partial-contract messages may propagate out of
 * render(); this arbitrary message must be contained as exactly
 * "template rendering failed" with no message and no partial-output leak.
 */
?>partial-before-invalid-argument<?php

throw new \InvalidArgumentException(
    'private-canary-marker' . DIRECTORY_SEPARATOR . 'secret' . DIRECTORY_SEPARATOR . 'template.php'
);
