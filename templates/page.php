<?php
declare(strict_types=1);
/**
 * Minimal page template for Task 1 routes and the Task 2 locale switch.
 * Task 3 replaces this with the accessible layout; all output is
 * context-encoded here. Logout omits every form variable and never issues a
 * fresh token after session destruction.
 *
 * @var string $title
 * @var string $heading
 * @var string $locale
 * @var string|null $csrfToken
 * @var string|null $languageLabel
 * @var string|null $languageSwitchLabel
 * @var string|null $localeDeLabel
 * @var string|null $localeEnLabel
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
<?php if (isset($csrfToken, $languageLabel, $languageSwitchLabel, $localeDeLabel, $localeEnLabel)): ?>
<form method="post" action="/locale">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
<label for="locale"><?= htmlspecialchars($languageLabel, ENT_QUOTES, 'UTF-8') ?></label>
<select id="locale" name="locale">
<option value="de-DE"<?= $locale === 'de-DE' ? ' selected="selected"' : '' ?>><?= htmlspecialchars($localeDeLabel, ENT_QUOTES, 'UTF-8') ?></option>
<option value="en-GB"<?= $locale === 'en-GB' ? ' selected="selected"' : '' ?>><?= htmlspecialchars($localeEnLabel, ENT_QUOTES, 'UTF-8') ?></option>
</select>
<button type="submit"><?= htmlspecialchars($languageSwitchLabel, ENT_QUOTES, 'UTF-8') ?></button>
</form>
<?php endif; ?>
</main>
</body>
</html>
