<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Tests\Framework\TestCase;

final class EngineVersionTest extends TestCase
{
    public function testVersionIsSemver(): void
    {
        $this->assertSame('0.3.1', EngineVersion::VERSION);
        $this->assertSame(1, preg_match('/^\d+\.\d+\.\d+$/', EngineVersion::VERSION));
    }
}
