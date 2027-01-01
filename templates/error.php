<?php
declare(strict_types=1);
/**
 * Error template (M2 Task 1; dual context since the M2 Task 3 slice 3C1
 * compatibility fix).
 *
 * Legacy/direct context — required by ErrorController without a renderer, or
 * from any non-ViewRenderer scope (including static closures without $this,
 * as the pre-3C1 bootstrap did): emits the ORIGINAL pre-3C1 full document
 * (html lang, head with charset/viewport/title, body, main, one h1 with the
 * localized title, escaped message paragraph). ErrorController returns such
 * output untouched, so custom full-document templates passed as templatePath
 * are never nested or altered.
 *
 * Renderer context — required as layout content inside ViewRenderer::render:
 * emits ONLY the escaped message paragraph, because layout.php already
 * provides the document, the single h1 and the main landmark. The context is
 * detected via isset($this)/instanceof, which raises no undefined-$this
 * diagnostics in any scope.
 *
 * All dynamic values are escaped at their HTML context; all user-facing text
 * comes from the external dictionaries (pre-translated variables); the HTTP
 * status is carried by the response itself.
 *
 * @var int $status extracted by the legacy path; carried by the response
 * @var string $title localized error title (pre-translated)
 * @var string $message localized error message (pre-translated)
 * @var string $locale current locale
 */
$inRenderer = isset($this) && $this instanceof \OpenWealth\Http\ViewRenderer;
if ($inRenderer) {
    ?><p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
<?php
} else {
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
</main>
</body>
</html>
<?php
}
