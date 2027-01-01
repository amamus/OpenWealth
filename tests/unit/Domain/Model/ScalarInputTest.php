<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\ScalarInput;
use OpenWealth\Tests\Framework\TestCase;

final class ScalarInputTest extends TestCase
{
    public function testConfirmedIntegerZeroRoundTripsWithoutBecomingMissing(): void
    {
        $input = ScalarInput::fromArray(['value' => 0, 'provenance' => 'confirmed']);

        $this->assertTrue($input->isKnown());
        $this->assertSame(0, $input->requireKnown());
        $this->assertSame(['value' => 0, 'provenance' => 'confirmed'], $input->toArray());
    }

    public function testEstimatedRateRoundTripsAsAFloat(): void
    {
        $input = ScalarInput::fromArray(['value' => 0.048, 'provenance' => 'estimated']);

        $this->assertSame(0.048, $input->requireKnown());
        $this->assertSame(['value' => 0.048, 'provenance' => 'estimated'], $input->toArray());
    }

    public function testUnknownScalarCannotBeReadAsZero(): void
    {
        $input = new ScalarInput(null, Provenance::Unknown);

        $this->assertFalse($input->isKnown());
        $this->assertNull($input->value);
        $this->assertSame(['value' => null, 'provenance' => 'unknown'], $input->toArray());
        $this->assertThrows(
            static fn (): int|float|string => $input->requireKnown(),
            IncompleteInputException::class
        );
    }

    public function testScalarRejectsNonFiniteFloatsAndMismatchedProvenance(): void
    {
        $this->assertThrows(
            static fn (): ScalarInput => new ScalarInput(INF, Provenance::Estimated),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScalarInput => new ScalarInput(null, Provenance::Confirmed),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScalarInput => new ScalarInput(0, Provenance::Unknown),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalScalarRejectsMissingUnknownAndMalformedFields(): void
    {
        $this->assertThrows(
            static fn (): ScalarInput => ScalarInput::fromArray(['value' => 0]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScalarInput => ScalarInput::fromArray([
                'value' => 0,
                'provenance' => 'confirmed',
                'unexpected' => true,
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScalarInput => ScalarInput::fromArray([
                'value' => [],
                'provenance' => 'confirmed',
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScalarInput => ScalarInput::fromArray([
                'value' => 0,
                'provenance' => 'guessed',
            ]),
            \InvalidArgumentException::class
        );
    }
}
