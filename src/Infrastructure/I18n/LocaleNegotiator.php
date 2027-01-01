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
    private const MAX_HEADER_BYTES = 1024;
    private const MAX_HEADER_ENTRIES = 16;

    private string $currentLocale;
    private bool $requestScope = false;
    private ?string $acceptLanguage = null;

    public function __construct(private readonly string $defaultLocale)
    {
        $this->requireSupported($defaultLocale);
        $this->currentLocale = $defaultLocale;
    }

    public function defaultLocale(): string
    {
        return $this->defaultLocale;
    }

    public function locale(): string
    {
        // Retained request locale remains readable after scope exit/session
        // destruction for logout and error rendering. Only the next beginRequest
        // resets it; this method never reads or starts a session.
        return $this->currentLocale;
    }

    public function beginRequest(?string $acceptLanguage): void
    {
        // Runs before admission: bounded, non-rejecting header/default
        // negotiation only. No session superglobal is read and no state is written.
        $this->requestScope = false;
        $this->acceptLanguage = $acceptLanguage;
        $this->currentLocale = $this->negotiate(null, null, $acceptLanguage);
    }

    public function enterRequestScope(): void
    {
        if ($this->requestScope) {
            throw new \LogicException('Locale request scope is already active');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('Locale request scope requires an active admitted session');
        }

        $persisted = $_SESSION['locale'] ?? null;
        if (!is_string($persisted)) {
            $persisted = null;
        }
        // Read-only scope entry: invalid persisted values are ignored and are
        // never normalized, rewritten, or used as dictionary paths here.
        $this->currentLocale = $this->negotiate(null, $persisted, $this->acceptLanguage);
        $this->requestScope = true;
    }

    public function exitRequestScope(): void
    {
        // Idempotent and session-free. The retained locale remains available to
        // outer error rendering; beginRequest prevents cross-request leakage.
        $this->requestScope = false;
        $this->acceptLanguage = null;
    }

    public function select(string $explicit): string
    {
        if (!$this->requestScope || session_status() !== PHP_SESSION_ACTIVE) {
            throw new \LogicException('Locale selection requires an active admitted request scope');
        }

        // Validation happens before any write. Production controllers reach this
        // method only after CSRF validation; scope/session LogicExceptions are
        // deliberately not converted into client validation responses.
        $selected = $this->negotiate($explicit, null, $this->acceptLanguage);
        $_SESSION['locale'] = $selected;
        $this->currentLocale = $selected;
        return $selected;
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
        if ($acceptLanguage === null) {
            return null;
        }
        // Bound all pre-admission work before explode/regex processing. The
        // length check short-circuits first, so huge headers are not scanned.
        if (strlen($acceptLanguage) > self::MAX_HEADER_BYTES
            || substr_count($acceptLanguage, ',') >= self::MAX_HEADER_ENTRIES
        ) {
            return null;
        }
        if (trim($acceptLanguage) === '') {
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
