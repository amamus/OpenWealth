<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\ScalarInput;

/** Basic canonical mortgage input; calculation and refinancing behavior remain separate. */
final class Mortgage
{
    public function __construct(
        public readonly string $id,
        public readonly string $propertyId,
        public readonly MoneyInput $outstandingPrincipalCents,
        public readonly ScalarInput $annualNominalRate,
        public readonly ScalarInput $disclosedEffectiveAnnualRate,
        public readonly ScalarInput $initialRepaymentRate,
        public readonly ScalarInput $currentRepaymentRate,
        public readonly MoneyInput $monthlyPaymentCents,
        public readonly ScalarInput $repaymentTermMonths,
        public readonly ScalarInput $fixationStartDate,
        public readonly ScalarInput $fixationEndDate,
        public readonly MoneyInput $residualDebtCents,
        public readonly ScalarInput $residualDebtDate,
    ) {
        CanonicalCodec::id($id);
        CanonicalCodec::id($propertyId);
        foreach ([$outstandingPrincipalCents, $monthlyPaymentCents, $residualDebtCents] as $money) {
            if ($money->cents !== null && $money->cents < 0) {
                throw new \InvalidArgumentException('Mortgage monetary inputs must be >= 0');
            }
        }
        foreach ([
            $annualNominalRate, $disclosedEffectiveAnnualRate,
            $initialRepaymentRate, $currentRepaymentRate,
        ] as $rate) {
            $value = CanonicalCodec::knownFloat($rate);
            if ($value !== null && $value < 0.0) {
                throw new \InvalidArgumentException('Mortgage rates must be >= 0');
            }
        }
        $term = CanonicalCodec::knownInt($repaymentTermMonths);
        if ($term !== null && $term < 0) {
            throw new \InvalidArgumentException('Repayment term must be >= 0');
        }
        $fixationStart = CanonicalCodec::knownDate($fixationStartDate);
        $fixationEnd = CanonicalCodec::knownDate($fixationEndDate);
        if ($fixationStart !== null && $fixationEnd !== null && $fixationEnd < $fixationStart) {
            throw new \InvalidArgumentException('Fixation end must not precede fixation start');
        }
        CanonicalCodec::knownDate($residualDebtDate);
        if (
            $residualDebtCents->cents !== null
            && $residualDebtDate->provenance === Provenance::NotApplicable
        ) {
            throw new \InvalidArgumentException('A known residual debt cannot have a not-applicable date');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'propertyId' => $this->propertyId,
            'outstandingPrincipalCents' => $this->outstandingPrincipalCents->toArray(),
            'annualNominalRate' => $this->annualNominalRate->toArray(),
            'disclosedEffectiveAnnualRate' => $this->disclosedEffectiveAnnualRate->toArray(),
            'initialRepaymentRate' => $this->initialRepaymentRate->toArray(),
            'currentRepaymentRate' => $this->currentRepaymentRate->toArray(),
            'monthlyPaymentCents' => $this->monthlyPaymentCents->toArray(),
            'repaymentTermMonths' => $this->repaymentTermMonths->toArray(),
            'fixationStartDate' => $this->fixationStartDate->toArray(),
            'fixationEndDate' => $this->fixationEndDate->toArray(),
            'residualDebtCents' => $this->residualDebtCents->toArray(),
            'residualDebtDate' => $this->residualDebtDate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'propertyId', 'outstandingPrincipalCents', 'annualNominalRate',
            'disclosedEffectiveAnnualRate', 'initialRepaymentRate', 'currentRepaymentRate',
            'monthlyPaymentCents', 'repaymentTermMonths', 'fixationStartDate',
            'fixationEndDate', 'residualDebtCents', 'residualDebtDate',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            propertyId: CanonicalCodec::id($data['propertyId']),
            outstandingPrincipalCents: CanonicalCodec::money($data['outstandingPrincipalCents']),
            annualNominalRate: CanonicalCodec::scalar($data['annualNominalRate']),
            disclosedEffectiveAnnualRate: CanonicalCodec::scalar($data['disclosedEffectiveAnnualRate']),
            initialRepaymentRate: CanonicalCodec::scalar($data['initialRepaymentRate']),
            currentRepaymentRate: CanonicalCodec::scalar($data['currentRepaymentRate']),
            monthlyPaymentCents: CanonicalCodec::money($data['monthlyPaymentCents']),
            repaymentTermMonths: CanonicalCodec::scalar($data['repaymentTermMonths']),
            fixationStartDate: CanonicalCodec::scalar($data['fixationStartDate']),
            fixationEndDate: CanonicalCodec::scalar($data['fixationEndDate']),
            residualDebtCents: CanonicalCodec::money($data['residualDebtCents']),
            residualDebtDate: CanonicalCodec::scalar($data['residualDebtDate']),
        );
    }
}
