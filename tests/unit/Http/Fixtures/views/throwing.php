<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture: emits partial output, opens a NESTED output
 * buffer, then throws a Throwable whose message carries a diagnostic marker
 * that must never leak into the caller-visible message.
 */
?>partial-output-marker-<?php
ob_start();
echo 'inner-buffer-marker';
throw new \RuntimeException('fixture-diagnostic-marker raw diagnostic text');
