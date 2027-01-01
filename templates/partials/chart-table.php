<?php
declare(strict_types=1);
/**
 * Reusable chart table alternative (M2 Task 3 slice 3B).
 *
 * A real <table> alternative for charts: escaped <caption>, column headers
 * with scope="col", row labels with scope="row", and escaped cells. It is a
 * tabular alternative independent of colour and JavaScript (no scripts, no
 * inline styles, no colour-dependent meaning) and hardcodes no user-facing
 * text — every label is a translation key resolved through the shared
 * Translator at render time, so locale switches change the rendered text
 * with unchanged variables. Cell values are caller-formatted display
 * strings (no financial logic here).
 *
 * Runs in the ViewRenderer method scope ($this = ViewRenderer); every
 * dynamic value is escaped at its HTML context.
 *
 * @var string $captionKey translation key for the <caption>
 * @var list<string> $columnKeys translation keys for the <th scope="col"> headers
 * @var list<array{labelKey: string, cells: list<string>}> $rows row label key plus cell display strings
 */
?><table>
<caption><?= $this->escape($this->trans($captionKey)) ?></caption>
<thead>
<tr><?php foreach ($columnKeys as $columnKey): ?><th scope="col"><?= $this->escape($this->trans($columnKey)) ?></th><?php endforeach; ?></tr>
</thead>
<tbody>
<?php foreach ($rows as $row): ?><tr><th scope="row"><?= $this->escape($this->trans($row['labelKey'])) ?></th><?php foreach ($row['cells'] as $cell): ?><td><?= $this->escape($cell) ?></td><?php endforeach; ?></tr>
<?php endforeach; ?></tbody>
</table>
