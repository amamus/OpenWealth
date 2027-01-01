<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** @internal Strict canonical-array primitives shared by immutable input objects. */
final class CanonicalCodec
{
    /** @param array<array-key, mixed> $data @param list<string> $expected */
    public static function exactKeys(array $data, array $expected): void
    {
        $actual = array_keys($data);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new \InvalidArgumentException('Canonical object keys do not match the schema');
        }
    }

    public static function id(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('Invalid opaque technical identifier');
        }
        return $value;
    }

    public static function money(mixed $value): MoneyInput
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Canonical monetary input must be an object');
        }
        return MoneyInput::fromArray($value);
    }

    public static function scalar(mixed $value): ScalarInput
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Canonical scalar input must be an object');
        }
        return ScalarInput::fromArray($value);
    }

    /** @return list<mixed> */
    public static function list(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException('Canonical collection must be a list');
        }
        return $value;
    }

    /** @return array<array-key, mixed> */
    public static function object(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Canonical nested object must be an array');
        }
        return $value;
    }

    /** @param class-string $class @return list<object> */
    public static function objects(mixed $value, string $class): array
    {
        $result = [];
        foreach (self::list($value) as $item) {
            $result[] = $class::fromArray(self::object($item));
        }
        return $result;
    }

    public static function knownString(ScalarInput $input): ?string
    {
        if ($input->value === null) {
            return null;
        }
        if (!is_string($input->value)) {
            throw new \InvalidArgumentException('Expected a string input');
        }
        return $input->value;
    }

    public static function knownFloat(ScalarInput $input): ?float
    {
        if ($input->value === null) {
            return null;
        }
        if (!is_float($input->value)) {
            throw new \InvalidArgumentException('Expected a floating-point ratio');
        }
        return $input->value;
    }

    public static function knownInt(ScalarInput $input): ?int
    {
        if ($input->value === null) {
            return null;
        }
        if (!is_int($input->value)) {
            throw new \InvalidArgumentException('Expected an integer input');
        }
        return $input->value;
    }

    public static function isValidDate(string $value): bool
    {
        if (str_contains($value, "\0")) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value;
    }

    public static function knownDate(ScalarInput $input): ?string
    {
        $value = self::knownString($input);
        if ($value === null) {
            return null;
        }
        if (!self::isValidDate($value)) {
            throw new \InvalidArgumentException('Expected a real ISO calendar date');
        }
        return $value;
    }
}
