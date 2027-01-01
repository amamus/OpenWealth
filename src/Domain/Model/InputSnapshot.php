<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

use OpenWealth\Domain\Household\Household;
use OpenWealth\Domain\Investment\Portfolio;
use OpenWealth\Domain\Property\AcquisitionInput;
use OpenWealth\Domain\Property\Property;

/** One schema-versioned canonical financial input snapshot. */
final class InputSnapshot
{
    /**
     * @param list<Property> $properties
     * @param list<Portfolio> $portfolios
     */
    public function __construct(
        public readonly int $schemaVersion,
        public readonly ScalarInput $effectiveDate,
        public readonly Household $household,
        public readonly array $properties,
        public readonly AcquisitionInput $acquisition,
        public readonly array $portfolios,
    ) {
        if ($schemaVersion !== SchemaVersion::INPUT_SCHEMA_VERSION) {
            throw new \InvalidArgumentException('Unsupported input schema version');
        }
        CanonicalCodec::knownDate($effectiveDate);
        foreach ($properties as $property) {
            if (!$property instanceof Property) {
                throw new \InvalidArgumentException('Invalid property collection');
            }
        }
        foreach ($portfolios as $portfolio) {
            if (!$portfolio instanceof Portfolio) {
                throw new \InvalidArgumentException('Invalid portfolio collection');
            }
        }
        $this->assertUniqueIds($properties);
        $this->assertUniqueIds($portfolios);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => $this->schemaVersion,
            'effectiveDate' => $this->effectiveDate->toArray(),
            'household' => $this->household->toArray(),
            'properties' => array_map(static fn (Property $property): array => $property->toArray(), $this->properties),
            'acquisition' => $this->acquisition->toArray(),
            'portfolios' => array_map(static fn (Portfolio $portfolio): array => $portfolio->toArray(), $this->portfolios),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'schemaVersion', 'effectiveDate', 'household',
            'properties', 'acquisition', 'portfolios',
        ]);
        $schemaVersion = $data['schemaVersion'];
        if (!is_int($schemaVersion) || $schemaVersion !== SchemaVersion::INPUT_SCHEMA_VERSION) {
            throw new \InvalidArgumentException('Unsupported or invalid input schema version');
        }
        return new self(
            schemaVersion: $schemaVersion,
            effectiveDate: CanonicalCodec::scalar($data['effectiveDate']),
            household: Household::fromArray(CanonicalCodec::object($data['household'])),
            properties: CanonicalCodec::objects($data['properties'], Property::class),
            acquisition: AcquisitionInput::fromArray(CanonicalCodec::object($data['acquisition'])),
            portfolios: CanonicalCodec::objects($data['portfolios'], Portfolio::class),
        );
    }

    /** @param list<object> $items */
    private function assertUniqueIds(array $items): void
    {
        $seen = [];
        foreach ($items as $item) {
            if (isset($seen[$item->id])) {
                throw new \InvalidArgumentException('Duplicate technical identifier');
            }
            $seen[$item->id] = true;
        }
    }
}
