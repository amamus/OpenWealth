<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture (suppression control): an @-suppressed
 * E_USER_WARNING must NOT trigger containment — render() succeeds, the
 * complete output is returned, and the suppressed diagnostic reaches no
 * error handler at all (neither the renderer's containment handler nor the
 * handler that was active before render).
 */
?>before-suppressed<?php

@trigger_error('suppressed-canary-marker', E_USER_WARNING);

?>after-suppressed-marker
