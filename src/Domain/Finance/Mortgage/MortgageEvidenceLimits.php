<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

/** Absolute bounds for generating and independently verifying mortgage evidence. */
final class MortgageEvidenceLimits
{
    public const MAX_CANDIDATES = 64;
    public const MAX_TOTAL_POSTING_CALCULATIONS = 1_000_000;

    /** floor(1_000_000 / (64 candidates * generation+verification factor 2)). */
    public const MAX_TERM_MONTHS = 7_812;

    public static function validateHorizon(int $month): void
    {
        if ($month < 1 || $month > self::MAX_TERM_MONTHS) {
            throw new \InvalidArgumentException('Mortgage evidence month is outside the absolute work bound');
        }
    }

    public static function validateCandidateCount(int $count): void
    {
        if ($count < 1 || $count > self::MAX_CANDIDATES) {
            throw new \InvalidArgumentException('Mortgage capacity candidate count is outside the work bound');
        }
    }

    public static function validateVerificationPostings(int $postings): void
    {
        if ($postings < 0 || $postings > intdiv(self::MAX_TOTAL_POSTING_CALCULATIONS, 2)) {
            throw new \InvalidArgumentException('Mortgage evidence verification work bound exceeded');
        }
    }
}
