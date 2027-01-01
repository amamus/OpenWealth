<?php
declare(strict_types=1);
/**
 * Error content partial (M2 Task 3 slice 3C1). Rendered inside layout.php
 * through the shared ViewRenderer (renderer path) or required directly by
 * ErrorController's legacy branch, which wraps it in the fixed pre-3C1
 * document shell — so this partial deliberately uses inline htmlspecialchars
 * (not $this->escape) and emits NO document, <main>, <h1> or navigation
 * wrappers of its own. The HTTP status is carried by the response itself; all
 * user-facing text comes from the external dictionaries (pre-translated
 * variables), and every dynamic value is escaped at its HTML context.
 *
 * @var string $message localized error message (pre-translated)
 */
?>
<p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
