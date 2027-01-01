<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture (hardening gap 2, native E_WARNING): emits
 * partial output, then includes a missing target so PHP raises a native
 * E_WARNING whose text names a path, then would emit more output. render()
 * must contain it as exactly "template rendering failed" without leaking
 * errstr, path or partial output, and emit no raw warning.
 */
?>partial-before-native-warning<?php

include 'definitely-missing-include-target.php';

?>after-native-warning-marker
