<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture: render-time locale/text delegation.
 * Outputs the HTML lang attribute from the shared negotiator, a translated
 * heading, and two escaped input variables. No session is used.
 *
 * @var string $name
 * @var string $canonical
 */
?><html lang="<?= $this->escape($this->locale()) ?>">
<body>
<h1><?= $this->escape($this->trans('route.home.heading')) ?></h1>
<p><?= $this->escape($name) ?></p>
<pre><?= $this->escape($canonical) ?></pre>
</body>
</html>
