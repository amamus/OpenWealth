<?php
declare(strict_types=1);

/**
 * OpenWealth front controller (M2 Task 1). Thin SAPI adapter: all
 * composition and behaviour lives in src/bootstrap.php (OpenWealth\run),
 * which the integration tests drive directly.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

// The raw body is read inside run() with a hard bound (at most
// http.max_body_bytes + 1 bytes) BEFORE any allocation; passing null
// triggers that bounded read. No unbounded file_get_contents('php://input').
OpenWealth\emit(OpenWealth\run(
    $_SERVER,
    $_GET,
    $_POST,
    null,
    dirname(__DIR__)
));
