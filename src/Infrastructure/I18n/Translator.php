<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

/**
 * External-dictionary translator with independent string and request-scoped
 * locale sources (M2 Task 1/2).
 *
 * Dictionaries are PHP files returning string arrays at
 * translations/<lang>/messages.php. String construction preserves the original
 * API and failure behavior. Negotiator-backed construction resolves only the
 * canonical current request locale and caches per locale; trans()/locale() do
 * not require an active session or scope, so logout/error rendering remains
 * safe after scope exit or session destruction.
 *
 * Missing keys and missing dictionaries fail loudly (RuntimeException)
 * instead of rendering raw key names.
 */
final class Translator
{
    private readonly string|LocaleNegotiator $localeSource;
    private readonly string $dictionaryDir;

    /** @var array<string, string>|null */
    private ?array $messages = null;

    /** @var array<string, array<string, string>> */
    private array $dictionaryCache = [];

    public function __construct(string|LocaleNegotiator $locale, string $dictionaryDir)
    {
        $this->localeSource = $locale;
        $this->dictionaryDir = rtrim($dictionaryDir, '/\\');
        if (is_string($locale)) {
            $this->messages = $this->loadDictionary($locale);
        }
    }

    public function trans(string $key): string
    {
        $messages = $this->currentMessages();
        $value = $messages[$key] ?? null;
        if (!is_string($value)) {
            throw new \RuntimeException('missing translation key: ' . $key);
        }
        return $value;
    }

    public function locale(): string
    {
        return is_string($this->localeSource)
            ? $this->localeSource
            : $this->localeSource->locale();
    }

    /** @internal Used by Kernel to enforce the exact shared locale graph. */
    public function localeNegotiator(): ?LocaleNegotiator
    {
        return $this->localeSource instanceof LocaleNegotiator ? $this->localeSource : null;
    }

    /** @return array<string, string> */
    private function currentMessages(): array
    {
        if (is_string($this->localeSource)) {
            if ($this->messages === null) {
                throw new \LogicException('String translator dictionary is not initialized');
            }
            return $this->messages;
        }

        // locale() is canonical because only LocaleNegotiator supplies it;
        // invalid persisted input never becomes a cache key or file path.
        $locale = $this->localeSource->locale();
        if (!isset($this->dictionaryCache[$locale])) {
            $this->dictionaryCache[$locale] = $this->loadDictionary($locale);
        }
        return $this->dictionaryCache[$locale];
    }

    /** @return array<string, string> */
    private function loadDictionary(string $locale): array
    {
        if (preg_match('/^[a-z]{2}(-[A-Za-z]{2})?$/', $locale) !== 1) {
            throw new \InvalidArgumentException('unsupported locale format: ' . $locale);
        }
        $lang = substr($locale, 0, 2);
        $file = $this->dictionaryDir . '/' . $lang . '/messages.php';
        if (!is_file($file)) {
            throw new \RuntimeException("translation dictionary missing for locale {$locale}");
        }
        $messages = require $file;
        if (!is_array($messages)) {
            throw new \RuntimeException("translation dictionary must return an array: {$file}");
        }
        foreach ($messages as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                throw new \RuntimeException("translation dictionary entries must be string pairs: {$file}");
            }
        }
        return $messages;
    }
}
