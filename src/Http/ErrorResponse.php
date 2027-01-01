<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Builds JSON error responses carrying a stable technical error code and,
 * when a translator is wired and the external dictionaries carry the code,
 * the localized equivalent message (fix round 1, Important 8 — owner ruling:
 * external equivalent de/en rendering rather than a machine-only contract
 * amendment).
 *
 * The code is a stable machine identifier (for example
 * "workload.rate_exceeded") and never changes with locale; the message is
 * user-facing text that comes ONLY from the external de/en dictionaries —
 * never hardcoded here. When no translator is wired or the dictionary lacks
 * the code, the response is code-only (dictionary coverage is regression-
 * pinned by TranslatorTest so the fallback never triggers in practice).
 */
final class ErrorResponse
{
    /** @param array<string, string> $headers */
    public static function withCode(int $status, string $code, array $headers = [], ?string $message = null): Response
    {
        if (preg_match('/^[a-z0-9]+(?:[._][a-z0-9]+)*$/', $code) !== 1) {
            throw new \InvalidArgumentException('invalid technical error code: ' . $code);
        }
        $error = ['code' => $code];
        if ($message !== null && $message !== '') {
            $error['message'] = $message;
        }
        $body = (string)json_encode(['error' => $error]);
        return new Response(
            $status,
            array_merge(['Content-Type' => 'application/json; charset=UTF-8'], $headers),
            $body
        );
    }

    /**
     * JSON error response with the stable technical code plus the localized
     * equivalent message when available.
     *
     * @param array<string, string> $headers
     */
    public static function localized(int $status, string $code, ?Translator $translator, array $headers = []): Response
    {
        return self::withCode($status, $code, $headers, self::messageFor($translator, $code));
    }

    /**
     * The localized message for a technical code, or null when no translator
     * is wired or the dictionary lacks the code (code-only fallback — never a
     * raw key name or hardcoded text).
     */
    public static function messageFor(?Translator $translator, string $code): ?string
    {
        if ($translator === null) {
            return null;
        }
        try {
            $message = $translator->trans($code);
            return $message === '' ? null : $message;
        } catch (\RuntimeException) {
            return null;
        }
    }
}
