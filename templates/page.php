<?php
declare(strict_types=1);
/**
 * Minimal page template for Task 1 routes (home, logout confirmation).
 * Task 3 replaces this with the accessible layout; all output is
 * context-encoded here.
 *
 * @var string $title
 * @var string $heading
 * @var string $locale
 */
?><!DOCTYPE html>
<html lang="<?= htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
</head>
<body>
<main>
<h1><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
</main>
</body>
</html>
