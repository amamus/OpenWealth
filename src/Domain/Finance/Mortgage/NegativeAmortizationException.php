<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

/**
 * Thrown when a payment does not cover the monthly interest, so the outstanding
 * principal would grow. Detected and communicated explicitly, never silent.
 */
final class NegativeAmortizationException extends \RuntimeException
{
}
