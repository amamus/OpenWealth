<?php
declare(strict_types=1);

/**
 * OpenWealth front controller (M2 Task 1). Thin SAPI adapter: all
 * composition and behaviour lives in src/bootstrap.php (OpenWealth\run),
 * which the integration tests drive directly.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

OpenWealth\emit(OpenWealth\run(
    $_SERVER,
    $_GET,
    $_POST,
    (string)file_get_contents('php://input'),
    dirname(__DIR__)
));
