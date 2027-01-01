<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Input;

use OpenWealth\Domain\Model\InputSchema;

/**
 * Bounded JSON boundary for canonical snapshots; semantic validation stays in Domain.
 * JSON integer tokens become floats only where the canonical schema declares a float.
 */
final class JsonSnapshotCodec
{
    public function __construct(
        private readonly int $maxDecodeBytes = 65536,
        private readonly int $maxDepth = 32,
    ) {
        if ($maxDecodeBytes <= 0 || $maxDepth <= 0 || $maxDepth > 512) {
            throw new \InvalidArgumentException('Invalid JSON codec bounds');
        }
    }

    public function maxDecodeBytes(): int
    {
        return $this->maxDecodeBytes;
    }

    /** @return array<array-key, mixed> */
    public function decode(string $json): array
    {
        if (strlen($json) > $this->maxDecodeBytes) {
            throw new \InvalidArgumentException('Canonical snapshot JSON exceeds the decode bound');
        }
        try {
            $data = json_decode($json, true, $this->maxDepth, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Invalid canonical snapshot JSON');
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new \InvalidArgumentException('Canonical snapshot JSON must be an object');
        }
        return $this->normalizeRoot($data);
    }

    /** @param array<array-key, mixed> $data */
    public function encode(array $data): string
    {
        if (array_is_list($data)) {
            throw new \InvalidArgumentException('Canonical snapshot JSON must be an object');
        }
        try {
            $json = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                $this->maxDepth
            );
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Canonical snapshot JSON encoding failed');
        }
        if (!is_string($json)) {
            throw new \InvalidArgumentException('Canonical snapshot JSON encoding failed');
        }
        return $json;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function normalizeRoot(array $data): array
    {
        if (array_key_exists('household', $data) && is_array($data['household'])) {
            $data['household'] = $this->normalizeObject($data['household'], InputSchema::household());
        }
        if (array_key_exists('properties', $data) && is_array($data['properties'])) {
            $data['properties'] = $this->normalizeList($data['properties'], InputSchema::property());
        }
        if (array_key_exists('acquisition', $data) && is_array($data['acquisition'])) {
            $acquisition = $data['acquisition'];
            if (array_key_exists('value', $acquisition) && is_array($acquisition['value'])) {
                $acquisition['value'] = $this->normalizeObject(
                    $acquisition['value'],
                    InputSchema::acquisition()
                );
                $data['acquisition'] = $acquisition;
            }
        }
        if (array_key_exists('portfolios', $data) && is_array($data['portfolios'])) {
            $data['portfolios'] = $this->normalizeList($data['portfolios'], InputSchema::portfolio());
        }
        return $data;
    }

    /**
     * @param array<array-key, mixed> $object
     * @param array<string, array<string, mixed>> $schema
     * @return array<array-key, mixed>
     */
    private function normalizeObject(array $object, array $schema): array
    {
        foreach ($schema as $key => $rule) {
            if (array_key_exists($key, $object)) {
                $object[$key] = $this->normalizeField($object[$key], $rule);
            }
        }
        return $object;
    }

    /**
     * @param array<array-key, mixed> $items
     * @param array<string, array<string, mixed>> $schema
     * @return array<array-key, mixed>
     */
    private function normalizeList(array $items, array $schema): array
    {
        foreach ($items as $index => $item) {
            if (is_array($item)) {
                $items[$index] = $this->normalizeObject($item, $schema);
            }
        }
        return $items;
    }

    /** @param array<string, mixed> $rule */
    private function normalizeField(mixed $value, array $rule): mixed
    {
        switch ($rule['kind']) {
            case 'scalar':
                if (
                    ($rule['type'] ?? null) === 'float'
                    && is_array($value)
                    && array_key_exists('value', $value)
                    && is_int($value['value'])
                ) {
                    $value['value'] = (float)$value['value'];
                }
                return $value;

            case 'object':
                return is_array($value)
                    ? $this->normalizeObject($value, $rule['schema'])
                    : $value;

            case 'list':
                return is_array($value)
                    ? $this->normalizeList($value, $rule['schema'])
                    : $value;

            default:
                return $value;
        }
    }
}
