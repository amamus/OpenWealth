<?php
declare(strict_types=1);
/**
 * Error page template (M2 Task 1). All variables are pre-translated strings
 * or integers; every string output is context-encoded here.
 *
 * @var int $status
 * @var string $title
 * @var string $message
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
<h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
<p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
<p>Status: <?= $status ?></p>
</main>
</body>
</html>
