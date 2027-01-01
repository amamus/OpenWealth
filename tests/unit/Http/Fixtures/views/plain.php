<?php
declare(strict_types=1);
/**
 * ViewRenderer test fixture: basic render with one escaped variable.
 * Templates required by ViewRenderer::render() run in the renderer's method
 * scope, so $this is the ViewRenderer (escape/trans/locale API).
 *
 * @var string $name
 */
?><!--plain-fixture--><p class="greeting"><?= $this->escape($name) ?></p>
