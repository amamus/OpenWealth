<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

/**
 * Thrown when a payment does not cover the monthly interest, so the outstanding
 * principal would grow. Detected and communicated explicitly, never silent.
 */
final class NegativeAmortizationException extends \RuntimeException
{
    /** @param list<AmortizationEntry> $entries */
    public function __construct(
        string $message,
        public readonly MortgageFailureEvidence $failure,
        public readonly array $entries,
    ) {
        parent::__construct($message);
    }
}
