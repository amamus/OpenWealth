<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance;

/**
 * Version of the financial calculation engine. Bumped whenever calculation
 * behaviour changes, so saved results remain interpretable (see FINANCIAL_MODEL.md).
 */
final class EngineVersion
{
    public const VERSION = '0.1.1';
}
