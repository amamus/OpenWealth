<?php
declare(strict_types=1);
/**
 * Reusable slider field (M2 Task 3 slice 3B).
 *
 * Every range slider is paired with an exact <input type="number"> carrying
 * the SAME min/max/step/value contract. A programmatic <label for> matches
 * the NUMERICAL input id, and the range takes its accessible name from the
 * same label via aria-labelledby. The range preview and the authoritative
 * number field submit DISTINCT names (enforced below) so two values are
 * never ambiguously submitted. Every id/name/label/value attribute is
 * escaped; no user-facing text is hardcoded — the label is a translation
 * key resolved through the shared Translator at render time. No JavaScript
 * and no financial calculation live here (previews are interaction only;
 * authoritative results come from PHP). Slice 3C2 adds the matching
 * data-slider-field/data-slider-range/data-slider-number hooks consumed by
 * the deferred local public/assets/app.js (progressive value
 * synchronization only); no inline event handlers are rendered.
 *
 * Runs in the ViewRenderer method scope ($this = ViewRenderer).
 *
 * @var string $id base id; range "{id}-range", number "{id}-number", label "{id}-label"
 * @var string $labelKey translation key for the visible label text
 * @var string $rangeName submitted name of the range preview input
 * @var string $numberName submitted name of the authoritative number input (must differ from $rangeName)
 * @var int|float $min
 * @var int|float $max
 * @var int|float $step
 * @var int|float $value
 */
if (!is_string($id) || !is_string($labelKey) || !is_string($rangeName) || !is_string($numberName)) {
    throw new \InvalidArgumentException('slider id, label key and submitted names must be strings');
}
if ($rangeName === $numberName) {
    throw new \InvalidArgumentException('range and number submitted names must differ');
}
foreach (['min' => $min, 'max' => $max, 'step' => $step, 'value' => $value] as $bound) {
    if (!is_int($bound) && !is_float($bound)) {
        throw new \InvalidArgumentException('slider bounds must be integers or floats');
    }
}
$rangeId = $id . '-range';
$numberId = $id . '-number';
$labelId = $id . '-label';
$minAttr = $this->escape((string) $min);
$maxAttr = $this->escape((string) $max);
$stepAttr = $this->escape((string) $step);
$valueAttr = $this->escape((string) $value);
?><div class="slider-field" data-slider-field>
<label id="<?= $this->escape($labelId) ?>" for="<?= $this->escape($numberId) ?>"><?= $this->escape($this->trans($labelKey)) ?></label>
<input type="range" id="<?= $this->escape($rangeId) ?>" name="<?= $this->escape($rangeName) ?>" min="<?= $minAttr ?>" max="<?= $maxAttr ?>" step="<?= $stepAttr ?>" value="<?= $valueAttr ?>" aria-labelledby="<?= $this->escape($labelId) ?>" data-slider-range>
<input type="number" id="<?= $this->escape($numberId) ?>" name="<?= $this->escape($numberName) ?>" min="<?= $minAttr ?>" max="<?= $maxAttr ?>" step="<?= $stepAttr ?>" value="<?= $valueAttr ?>" data-slider-number>
</div>
