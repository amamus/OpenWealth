<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/**
 * Version of the canonical financial input model. Saved snapshots record this
 * version so historical inputs remain loadable after schema evolution.
 */
final class SchemaVersion
{
    public const INPUT_SCHEMA_VERSION = 1;
}
