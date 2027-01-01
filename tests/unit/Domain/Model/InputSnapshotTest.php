<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;

final class InputSnapshotTest extends TestCase
{
    public function testCanonicalSnapshotRoundTripPreservesEveryGroupAndCollectionOrder(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['properties'][0]['mortgages'][] = CanonicalSnapshotFixtures::mortgageData(
            'mortgage-second',
            'property-2',
            50000000,
            200000
        );

        $snapshot = InputSnapshot::fromArray($data);

        $this->assertSame($data, $snapshot->toArray());
        $this->assertSame(1, $snapshot->schemaVersion);
        $this->assertSame('income-2', $snapshot->household->incomeSources[0]->id);
        $this->assertSame('income-1', $snapshot->household->incomeSources[1]->id);
        $this->assertSame('property-2', $snapshot->properties[0]->id);
        $this->assertSame('property-1', $snapshot->properties[1]->id);
        $this->assertCount(2, $snapshot->properties[0]->mortgages);
        $this->assertSame('mortgage-property-2', $snapshot->properties[0]->mortgages[0]->id);
        $this->assertSame('mortgage-second', $snapshot->properties[0]->mortgages[1]->id);
        $this->assertSame('portfolio-2', $snapshot->portfolios[0]->id);
        $this->assertSame('portfolio-1', $snapshot->portfolios[1]->id);
        $this->assertSame(0, $snapshot->portfolios[1]->existingBalanceCents->requireKnownCents());
        $this->assertSame(80000000, $snapshot->acquisition->requireValue()->purchasePriceCents->requireKnownCents());
    }

    public function testEmptyCollectionsAndUnknownStatesRoundTripWithoutDefaults(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['effectiveDate'] = ['value' => null, 'provenance' => 'unknown'];
        $data['household']['borrowerProfiles'] = [];
        $data['household']['incomeSources'] = [];
        $data['household']['assets'] = [];
        $data['household']['liabilities'] = [];
        $data['household']['scheduledEvents'] = [];
        $data['properties'] = [];
        $data['portfolios'] = [];
        $data['acquisition'] = ['value' => null, 'provenance' => 'unknown'];

        $snapshot = InputSnapshot::fromArray($data);

        $this->assertSame($data, $snapshot->toArray());
        $this->assertNull($snapshot->effectiveDate->value);
        $this->assertSame('unknown', $snapshot->effectiveDate->provenance->value);
        $this->assertCount(0, $snapshot->household->incomeSources);
        $this->assertCount(0, $snapshot->properties);
        $this->assertCount(0, $snapshot->portfolios);
        $this->assertNull($snapshot->acquisition->value);
        $this->assertSame('unknown', $snapshot->acquisition->provenance->value);

        $notApplicableData = $data;
        $notApplicableData['acquisition'] = ['value' => null, 'provenance' => 'not_applicable'];
        $notApplicable = InputSnapshot::fromArray($notApplicableData);
        $this->assertSame($notApplicableData, $notApplicable->toArray());
        $this->assertSame('not_applicable', $notApplicable->acquisition->provenance->value);
    }

    public function testUnknownMissingAndWrongTypeSchemaVersionsAreRejected(): void
    {
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData(['schemaVersion' => 2])
            ),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData(['schemaVersion' => '1'])
            ),
            \InvalidArgumentException::class
        );

        $missing = CanonicalSnapshotFixtures::validData();
        unset($missing['schemaVersion']);
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData(['unexpected' => true])
            ),
            \InvalidArgumentException::class
        );
    }

    public function testDuplicatePropertyAndPortfolioIdentitiesAreRejected(): void
    {
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData([
                    'properties' => [
                        CanonicalSnapshotFixtures::propertyData('duplicate'),
                        CanonicalSnapshotFixtures::propertyData('duplicate'),
                    ],
                ])
            ),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData([
                    'portfolios' => [
                        CanonicalSnapshotFixtures::portfolioData('duplicate'),
                        CanonicalSnapshotFixtures::portfolioData('duplicate'),
                    ],
                ])
            ),
            \InvalidArgumentException::class
        );
    }

    public function testSnapshotRejectsInvalidDatesAndNonListCollections(): void
    {
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray(
                CanonicalSnapshotFixtures::validData([
                    'effectiveDate' => ['value' => '2027-02-29', 'provenance' => 'confirmed'],
                ])
            ),
            \InvalidArgumentException::class
        );

        $nonList = CanonicalSnapshotFixtures::validData();
        $nonList['properties']['property-1'] = CanonicalSnapshotFixtures::propertyData('property-1');
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray($nonList),
            \InvalidArgumentException::class
        );
    }
}
