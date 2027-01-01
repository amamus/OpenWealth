<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** Technical collection/work limits injected by the application boundary. */
final class InputLimits
{
    public function __construct(
        public readonly int $maxItemsPerCollection = 1000,
        public readonly int $maxTotalItems = 1000,
    ) {
        if ($maxItemsPerCollection <= 0 || $maxTotalItems <= 0) {
            throw new \InvalidArgumentException('Input limits must be > 0');
        }
    }
}
