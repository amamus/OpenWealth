<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** Origin and availability of a canonical input value. */
enum Provenance: string
{
    case Confirmed = 'confirmed';
    case Estimated = 'estimated';
    case Unknown = 'unknown';
    case NotApplicable = 'not_applicable';

    public function allowsValue(): bool
    {
        return match ($this) {
            self::Confirmed, self::Estimated => true,
            self::Unknown, self::NotApplicable => false,
        };
    }
}
