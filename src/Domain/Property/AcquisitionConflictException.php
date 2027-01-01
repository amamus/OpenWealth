<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

/** Raised when dual acquisition sources disagree; neither source is overwritten. */
final class AcquisitionConflictException extends \InvalidArgumentException
{
}
