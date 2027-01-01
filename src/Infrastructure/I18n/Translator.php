<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

/**
 * Minimal external-dictionary translator (M2 Task 1, controller ruling 1).
 *
 * Task 2 extends this API (locale negotiation, number parsing/formatting)
 * and the dictionaries rather than duplicating them. Dictionaries are PHP
 * files returning string arrays at translations/<lang>/messages.php, where
 * <lang> is the first two characters of the locale (de-DE → de, en-GB → en).
 *
 * Missing keys and missing dictionaries fail loudly (RuntimeException)
 * instead of rendering raw key names; Task 2 refines the production
 * fallback behaviour.
 */
final class Translator
{
    /** @var array<string, string> */
    private readonly array $messages;

    public function __construct(private readonly string $locale, string $dictionaryDir)
    {
        if (preg_match('/^[a-z]{2}(-[A-Za-z]{2})?$/', $locale) !== 1) {
            throw new \InvalidArgumentException('unsupported locale format: ' . $locale);
        }
        $lang = substr($locale, 0, 2);
        $file = rtrim($dictionaryDir, '/\\') . '/' . $lang . '/messages.php';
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
        $this->messages = $messages;
    }

    public function trans(string $key): string
    {
        $value = $this->messages[$key] ?? null;
        if (!is_string($value)) {
            throw new \RuntimeException('missing translation key: ' . $key);
        }
        return $value;
    }

    public function locale(): string
    {
        return $this->locale;
    }
}
