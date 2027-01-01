<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\ScheduledEvent;
use OpenWealth\Tests\Framework\TestCase;

final class ScheduledEventTest extends TestCase
{
    public function testCanonicalRoundTripPreservesDatedParentalLeaveAssumptions(): void
    {
        $data = [
            'id' => 'event-1',
            'type' => ['value' => 'parental_leave', 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-02-29', 'provenance' => 'estimated'],
            'amountCents' => ['value' => 150000, 'provenance' => 'estimated'],
            'factor' => ['value' => 0.5, 'provenance' => 'estimated'],
            'relatedEntityId' => ['value' => 'income-1', 'provenance' => 'confirmed'],
        ];

        $event = ScheduledEvent::fromArray($data);

        $this->assertSame($data, $event->toArray());
        $this->assertSame('2028-02-29', $event->effectiveDate->requireKnown());
        $this->assertSame(150000, $event->amountCents->requireKnownCents());
        $this->assertSame(0.5, $event->factor->requireKnown());
    }

    public function testNonFinancialEventKeepsNotApplicableFieldsDistinctFromUnknown(): void
    {
        $event = ScheduledEvent::fromArray(self::validData([
            'type' => ['value' => 'household_change', 'provenance' => 'confirmed'],
            'amountCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'factor' => ['value' => null, 'provenance' => 'not_applicable'],
            'relatedEntityId' => ['value' => null, 'provenance' => 'not_applicable'],
        ]));

        $this->assertSame('not_applicable', $event->amountCents->provenance->value);
        $this->assertSame('not_applicable', $event->factor->provenance->value);
        $this->assertSame('not_applicable', $event->relatedEntityId->provenance->value);
        $this->assertNull($event->amountCents->cents);
    }

    public function testUnknownEventDateIsNotReplacedWithToday(): void
    {
        $event = ScheduledEvent::fromArray(self::validData([
            'effectiveDate' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertNull($event->effectiveDate->value);
        $this->assertSame('unknown', $event->effectiveDate->provenance->value);
    }

    public function testEventRejectsInvalidDateAmountFactorAndReference(): void
    {
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData([
                'effectiveDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData([
                'amountCents' => ['value' => -1, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData([
                'factor' => ['value' => 1.5, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData([
                'relatedEntityId' => ['value' => 'bad id', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalEventRejectsUnsupportedTypeMissingAndUnknownKeys(): void
    {
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData([
                'type' => ['value' => 'identity_document_upload', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['effectiveDate']);
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): ScheduledEvent => ScheduledEvent::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'event-1',
            'type' => ['value' => 'part_time', 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2027-07-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'factor' => ['value' => 0.8, 'provenance' => 'estimated'],
            'relatedEntityId' => ['value' => 'income-1', 'provenance' => 'confirmed'],
        ], $overrides);
    }
}
