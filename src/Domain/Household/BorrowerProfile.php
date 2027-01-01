<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\ScalarInput;

/** Anonymous borrower profile; no name, birth date, employer or address is accepted. */
final class BorrowerProfile
{
    private const EMPLOYMENT_TYPES = ['employed', 'self_employed', 'civil_service', 'retired', 'other'];
    private const EMPLOYMENT_STATUSES = [
        'permanent', 'temporary', 'probation', 'part_time',
        'parental_leave', 'not_employed', 'retired', 'other',
    ];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $currentAge,
        public readonly ScalarInput $expectedRetirementAge,
        public readonly ScalarInput $employmentType,
        public readonly ScalarInput $employmentStatus,
        public readonly ScalarInput $probationEndDate,
    ) {
        CanonicalCodec::id($id);
        $currentAge = CanonicalCodec::knownInt($this->currentAge);
        $retirementAge = CanonicalCodec::knownInt($this->expectedRetirementAge);
        if ($currentAge !== null && $currentAge < 0) {
            throw new \InvalidArgumentException('Current age must be >= 0');
        }
        if ($retirementAge !== null && $retirementAge < 0) {
            throw new \InvalidArgumentException('Expected retirement age must be >= 0');
        }
        $employmentType = CanonicalCodec::knownString($this->employmentType);
        if ($employmentType !== null && !in_array($employmentType, self::EMPLOYMENT_TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported employment type');
        }
        $employmentStatus = CanonicalCodec::knownString($this->employmentStatus);
        if ($employmentStatus !== null && !in_array($employmentStatus, self::EMPLOYMENT_STATUSES, true)) {
            throw new \InvalidArgumentException('Unsupported employment status');
        }
        CanonicalCodec::knownDate($this->probationEndDate);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'currentAge' => $this->currentAge->toArray(),
            'expectedRetirementAge' => $this->expectedRetirementAge->toArray(),
            'employmentType' => $this->employmentType->toArray(),
            'employmentStatus' => $this->employmentStatus->toArray(),
            'probationEndDate' => $this->probationEndDate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'currentAge', 'expectedRetirementAge',
            'employmentType', 'employmentStatus', 'probationEndDate',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            currentAge: CanonicalCodec::scalar($data['currentAge']),
            expectedRetirementAge: CanonicalCodec::scalar($data['expectedRetirementAge']),
            employmentType: CanonicalCodec::scalar($data['employmentType']),
            employmentStatus: CanonicalCodec::scalar($data['employmentStatus']),
            probationEndDate: CanonicalCodec::scalar($data['probationEndDate']),
        );
    }
}
