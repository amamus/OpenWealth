<?php
declare(strict_types=1);

/**
 * OpenWealth front controller (M2 Task 1). Thin SAPI adapter: all
 * composition and behaviour lives in src/bootstrap.php (OpenWealth\run),
 * which the integration tests drive directly.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

// The application-owned raw read inside run() is hard-bounded to at most
// http.max_body_bytes + 1 bytes; passing null triggers that read. PHP may
// already have parsed and allocated form/multipart input before this file,
// so the host post_max_size configuration is a separate required bound.
OpenWealth\emit(OpenWealth\run(
    $_SERVER,
    $_GET,
    $_POST,
    null,
    dirname(__DIR__)
));
