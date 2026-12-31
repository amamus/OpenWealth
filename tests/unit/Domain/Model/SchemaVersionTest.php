<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Model\SchemaVersion;
use OpenWealth\Tests\Framework\TestCase;

final class SchemaVersionTest extends TestCase
{
    public function testInputSchemaVersionStartsAtOne(): void
    {
        $this->assertSame(1, SchemaVersion::INPUT_SCHEMA_VERSION);
    }
}
