<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

/** Checked revision/client-sequence arithmetic for exact JavaScript transport. */
final class WorkingStateRevision
{
    public const MAX = 9007199254740991;

    public static function assertRevision(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > self::MAX) {
            throw new WorkingStateException('invalid_revision');
        }
        return $value;
    }

    public static function assertClientSequence(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > self::MAX) {
            throw new WorkingStateException('invalid_client_sequence');
        }
        return $value;
    }

    public static function increment(mixed $revision): int
    {
        $current = self::assertRevision($revision);
        if ($current === self::MAX) {
            throw new WorkingStateException('revision_overflow');
        }
        // The cap is far below PHP_INT_MAX and is checked before this addition.
        return $current + 1;
    }

    /**
     * Pure client-response freshness, not server-currency proof across tabs.
     * Both values must equal the client's latest known request pair. Actual
     * browser timer debounce and real wire-cookie behavior remain deferred.
     */
    public static function isFresh(
        mixed $candidateRevision,
        mixed $candidateClientSequence,
        mixed $latestKnownRevision,
        mixed $latestKnownClientSequence,
    ): bool {
        $candidateRevision = self::assertRevision($candidateRevision);
        $candidateClientSequence = self::assertClientSequence($candidateClientSequence);
        $latestKnownRevision = self::assertRevision($latestKnownRevision);
        $latestKnownClientSequence = self::assertClientSequence($latestKnownClientSequence);
        return $candidateRevision === $latestKnownRevision
            && $candidateClientSequence === $latestKnownClientSequence;
    }
}
