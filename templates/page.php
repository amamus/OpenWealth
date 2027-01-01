<?php
declare(strict_types=1);
/**
 * Home/logout content partial (M2 Task 3 slice 3C1). Rendered inside
 * layout.php through the shared ViewRenderer; emits NO document, <main> or
 * <h1> wrappers of its own. The locale form is the primary navigation and
 * carries a translation-backed aria-label. Logout passes no form variables,
 * so no form, token field or navigation landmark is rendered and no fresh
 * token is issued after session destruction. All dynamic values are escaped
 * at their HTML context; no user-facing text is hardcoded.
 *
 * Runs in the ViewRenderer method scope ($this = ViewRenderer).
 *
 * @var string|null $csrfToken
 * @var string|null $languageLabel
 * @var string|null $languageSwitchLabel
 * @var string|null $localeDeLabel
 * @var string|null $localeEnLabel
 * @var string|null $locale current locale for the selected option
 */
if (isset($csrfToken, $languageLabel, $languageSwitchLabel, $localeDeLabel, $localeEnLabel)) {
    $currentLocale = isset($locale) && is_string($locale) ? $locale : $this->locale();
    ?>
<nav aria-label="<?= $this->escape($this->trans('navigation.primary')) ?>">
<form method="post" action="/locale">
<input type="hidden" name="_csrf" value="<?= $this->escape($csrfToken) ?>">
<label for="locale"><?= $this->escape($languageLabel) ?></label>
<select id="locale" name="locale">
<option value="de-DE"<?= $currentLocale === 'de-DE' ? ' selected="selected"' : '' ?>><?= $this->escape($localeDeLabel) ?></option>
<option value="en-GB"<?= $currentLocale === 'en-GB' ? ' selected="selected"' : '' ?>><?= $this->escape($localeEnLabel) ?></option>
</select>
<button type="submit"><?= $this->escape($languageSwitchLabel) ?></button>
</form>
</nav>
<?php
}
