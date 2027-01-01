<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** Raised when a calculation requires a value that is unknown or not applicable. */
final class IncompleteInputException extends \RuntimeException
{
}
