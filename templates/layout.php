<?php
declare(strict_types=1);
/**
 * Semantic document layout (M2 Task 3 slice 3C1).
 *
 * Renders the complete HTML document: UTF-8, mobile viewport, renderer-locale
 * <html lang>, escaped <title>, a translation-backed skip link to
 * #main-content, exactly one escaped <h1> and the semantic
 * <main id="main-content" tabindex="-1"> landmark. The page content comes
 * from contentTemplate/contentVariables rendered through the SAME contained
 * renderer (nested render), so there is NO raw-HTML content channel: every
 * dynamic value is escaped at its HTML context and content-template failures
 * are contained exactly like top-level ones (fixed message, buffer cleanup,
 * previous error handler restored). Primary navigation lives in the content
 * partial where navigation exists (page.php) with its own translation-backed
 * label. Local root-relative assets are linked from the head (slice 3C2):
 * theme.css values, app.css mobile-first rules and the deferred progressive
 * app.js — no inline styles, no inline scripts, no third-party URLs.
 *
 * Contract violations (missing or wrong-typed variables) fail closed into the
 * fixed containment message "template rendering failed".
 *
 * Runs in the ViewRenderer method scope ($this = ViewRenderer).
 *
 * @var string $title document title (escaped here)
 * @var string $heading single <h1> text (escaped here)
 * @var string|null $locale optional explicit lang override (default: renderer locale)
 * @var string $contentTemplate relative content template inside the renderer root
 * @var array<string, mixed> $contentVariables variables extracted for the content template
 */
if (!isset($title, $heading, $contentTemplate, $contentVariables)
    || !is_string($title)
    || !is_string($heading)
    || !is_string($contentTemplate)
    || !is_array($contentVariables)
) {
    throw new \InvalidArgumentException('layout requires string title, heading and content template plus array content variables');
}
$lang = isset($locale) && is_string($locale) && $locale !== '' ? $locale : $this->locale();
?><!DOCTYPE html>
<html lang="<?= $this->escape($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $this->escape($title) ?></title>
<link rel="stylesheet" href="/assets/theme.css">
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body>
<a href="#main-content"><?= $this->escape($this->trans('navigation.skip_to_content')) ?></a>
<main id="main-content" tabindex="-1">
<h1><?= $this->escape($heading) ?></h1>
<?= $this->render($contentTemplate, $contentVariables) ?>
</main>
</body>
</html>
