<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Tests\Framework\TestCase;

final class MoneyInputTest extends TestCase
{
    public function testConfirmedZeroIsKnownAndPreserved(): void
    {
        $input = new MoneyInput(0, Provenance::Confirmed);

        $this->assertTrue($input->isKnown());
        $this->assertSame(0, $input->requireKnownCents());
        $this->assertSame('confirmed', $input->provenance->value);
    }

    public function testEstimatedZeroRemainsDistinctFromConfirmedZero(): void
    {
        $input = new MoneyInput(0, Provenance::Estimated);

        $this->assertTrue($input->isKnown());
        $this->assertSame(0, $input->requireKnownCents());
        $this->assertSame('estimated', $input->provenance->value);
    }

    public function testUnknownCannotBeReadAsZero(): void
    {
        $input = new MoneyInput(null, Provenance::Unknown);

        $this->assertFalse($input->isKnown());
        $this->assertNull($input->cents);
        $this->assertThrows(
            static fn (): int => $input->requireKnownCents(),
            IncompleteInputException::class
        );
    }

    public function testNotApplicableIsDistinctFromUnknown(): void
    {
        $input = new MoneyInput(null, Provenance::NotApplicable);

        $this->assertFalse($input->isKnown());
        $this->assertNull($input->cents);
        $this->assertSame('not_applicable', $input->provenance->value);
        $this->assertSame('unknown', Provenance::Unknown->value);
    }

    public function testProvenanceAndValueMustAgree(): void
    {
        $this->assertThrows(
            static fn (): MoneyInput => new MoneyInput(null, Provenance::Confirmed),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): MoneyInput => new MoneyInput(0, Provenance::Unknown),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): MoneyInput => new MoneyInput(1, Provenance::NotApplicable),
            \InvalidArgumentException::class
        );
    }

    public function testMoneyInputEnforcesTheCentEnvelope(): void
    {
        $this->assertThrows(
            static fn (): MoneyInput => new MoneyInput(MonetaryMath::MAX_CENTS + 1, Provenance::Confirmed),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): MoneyInput => new MoneyInput(-MonetaryMath::MAX_CENTS - 1, Provenance::Estimated),
            \InvalidArgumentException::class
        );
    }
}
