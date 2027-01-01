<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

/**
 * Canonical de-DE/en-GB locale negotiation (M2 Task 2).
 *
 * Precedence is explicit selection, valid persisted selection, supported
 * Accept-Language entries by descending quality/original order, then the
 * configured default. Header aliases are case-insensitive; explicit and
 * persisted values must already be canonical. Malformed header entries are
 * ignored rather than allowed to disable an otherwise valid request.
 */
final class LocaleNegotiator
{
    public function __construct(private readonly string $defaultLocale)
    {
        $this->requireSupported($defaultLocale);
    }

    public function defaultLocale(): string
    {
        return $this->defaultLocale;
    }

    public function negotiate(?string $explicit, ?string $persisted, ?string $acceptLanguage): string
    {
        if ($explicit !== null) {
            return $this->requireSupported($explicit);
        }
        if ($persisted !== null && in_array($persisted, ['de-DE', 'en-GB'], true)) {
            return $persisted;
        }
        return $this->fromHeader($acceptLanguage) ?? $this->defaultLocale;
    }

    private function fromHeader(?string $acceptLanguage): ?string
    {
        if ($acceptLanguage === null || trim($acceptLanguage) === '') {
            return null;
        }

        $bestLocale = null;
        $bestQuality = -1;
        foreach (explode(',', $acceptLanguage) as $entry) {
            $parts = explode(';', $entry);
            $tag = trim((string)array_shift($parts));
            $locale = match (strtolower($tag)) {
                'de', 'de-de' => 'de-DE',
                'en', 'en-gb' => 'en-GB',
                default => null,
            };
            if ($locale === null) {
                continue;
            }

            $quality = 1000;
            foreach ($parts as $parameter) {
                if (preg_match('/^\s*q\s*=\s*(.*?)\s*$/i', $parameter, $matches) === 1) {
                    $quality = $this->quality($matches[1]);
                    if ($quality === null) {
                        continue 2;
                    }
                } elseif (preg_match('/^\s*q\b/i', $parameter) === 1) {
                    continue 2;
                }
            }
            if ($quality <= 0) {
                continue;
            }
            if ($quality > $bestQuality) {
                $bestQuality = $quality;
                $bestLocale = $locale;
            }
        }
        return $bestLocale;
    }

    /** Return quality in thousandths, or null for a malformed qvalue. */
    private function quality(string $value): ?int
    {
        if (preg_match('/^1(?:\.0{0,3})?$/D', $value) === 1) {
            return 1000;
        }
        if (preg_match('/^0(?:\.([0-9]{0,3}))?$/D', $value, $matches) === 1) {
            return (int)str_pad($matches[1] ?? '', 3, '0');
        }
        return null;
    }

    private function requireSupported(string $locale): string
    {
        if (!in_array($locale, ['de-DE', 'en-GB'], true)) {
            throw new \InvalidArgumentException('Unsupported locale');
        }
        return $locale;
    }
}
