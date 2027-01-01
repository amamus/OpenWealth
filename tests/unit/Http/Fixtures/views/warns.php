<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture (hardening gap 2): emits partial output, then
 * raises an unsuppressed user-level diagnostic at the level given by
 * $diagnosticLevel (E_USER_WARNING / E_USER_NOTICE / E_USER_DEPRECATED), then
 * would emit more output. render() must contain the diagnostic as exactly
 * "template rendering failed", clean every buffer, emit no raw warning and
 * leave the previous error handler restored. The variable name deliberately
 * avoids every renderer local (EXTR_SKIP would otherwise skip it).
 *
 * @var int $diagnosticLevel error level passed by the test
 */
?>partial-before-warning<?php

trigger_error('warning-canary-marker', $diagnosticLevel);

?>after-warning-marker
