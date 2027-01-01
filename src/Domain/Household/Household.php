<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\ScalarInput;

/** Aggregate anonymous household input with explicit provenance on every financial value. */
final class Household
{
    /**
     * @param list<BorrowerProfile> $borrowerProfiles
     * @param list<IncomeSource> $incomeSources
     * @param list<Asset> $assets
     * @param list<Liability> $liabilities
     * @param list<ScheduledEvent> $scheduledEvents
     */
    public function __construct(
        public readonly ScalarInput $memberCount,
        public readonly ScalarInput $dependentCount,
        public readonly array $borrowerProfiles,
        public readonly array $incomeSources,
        public readonly MoneyInput $regularLivingExpensesCents,
        public readonly ScalarInput $expenditureBasis,
        public readonly MoneyInput $otherRecurringExpensesCents,
        public readonly MoneyInput $existingMonthlySavingsCents,
        public readonly MoneyInput $currentInvestmentContributionsCents,
        public readonly MoneyInput $liquidCashCents,
        public readonly MoneyInput $emergencyReserveCents,
        public readonly ScalarInput $incomeGrowth,
        public readonly ScalarInput $expenseGrowth,
        public readonly ScalarInput $inflation,
        public readonly MoneyInput $childcareExpensesCents,
        public readonly MoneyInput $maintenanceObligationsCents,
        public readonly MoneyInput $expectedRetirementIncomeCents,
        public readonly array $assets,
        public readonly array $liabilities,
        public readonly array $scheduledEvents,
        public readonly HousingSituation $housing,
    ) {
        $members = CanonicalCodec::knownInt($memberCount);
        $dependents = CanonicalCodec::knownInt($dependentCount);
        if ($members !== null && $members < 1) {
            throw new \InvalidArgumentException('Household member count must be >= 1');
        }
        if ($dependents !== null && $dependents < 0) {
            throw new \InvalidArgumentException('Dependent count must be >= 0');
        }

        $this->assertTypes();
        $this->assertUniqueIds($borrowerProfiles);
        $this->assertUniqueIds($incomeSources);
        $this->assertUniqueIds($assets);
        $this->assertUniqueIds($liabilities);
        $this->assertUniqueIds($scheduledEvents);
        $this->assertEventReferences();

        foreach ($this->moneyInputs() as $money) {
            if ($money->cents !== null && $money->cents < 0) {
                throw new \InvalidArgumentException('Household monetary inputs must be >= 0');
            }
        }
        foreach ([$incomeGrowth, $expenseGrowth, $inflation] as $growth) {
            $value = CanonicalCodec::knownFloat($growth);
            if ($value !== null && $value <= -1.0) {
                throw new \InvalidArgumentException('Growth and inflation inputs must be > -1');
            }
        }

        $basis = CanonicalCodec::knownString($expenditureBasis);
        if ($basis !== null && !in_array($basis, ['actual', 'derived_assumption'], true)) {
            throw new \InvalidArgumentException('Unsupported expenditure basis');
        }
        if (
            $basis === 'derived_assumption'
            && $regularLivingExpensesCents->cents !== null
            && $regularLivingExpensesCents->provenance !== Provenance::Estimated
        ) {
            throw new \InvalidArgumentException('Derived expenditure must remain an estimated assumption');
        }
    }

    public function isDerivedExpenditureAssumption(): bool
    {
        return CanonicalCodec::knownString($this->expenditureBasis) === 'derived_assumption';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'memberCount' => $this->memberCount->toArray(),
            'dependentCount' => $this->dependentCount->toArray(),
            'borrowerProfiles' => array_map(static fn (BorrowerProfile $item): array => $item->toArray(), $this->borrowerProfiles),
            'incomeSources' => array_map(static fn (IncomeSource $item): array => $item->toArray(), $this->incomeSources),
            'regularLivingExpensesCents' => $this->regularLivingExpensesCents->toArray(),
            'expenditureBasis' => $this->expenditureBasis->toArray(),
            'otherRecurringExpensesCents' => $this->otherRecurringExpensesCents->toArray(),
            'existingMonthlySavingsCents' => $this->existingMonthlySavingsCents->toArray(),
            'currentInvestmentContributionsCents' => $this->currentInvestmentContributionsCents->toArray(),
            'liquidCashCents' => $this->liquidCashCents->toArray(),
            'emergencyReserveCents' => $this->emergencyReserveCents->toArray(),
            'incomeGrowth' => $this->incomeGrowth->toArray(),
            'expenseGrowth' => $this->expenseGrowth->toArray(),
            'inflation' => $this->inflation->toArray(),
            'childcareExpensesCents' => $this->childcareExpensesCents->toArray(),
            'maintenanceObligationsCents' => $this->maintenanceObligationsCents->toArray(),
            'expectedRetirementIncomeCents' => $this->expectedRetirementIncomeCents->toArray(),
            'assets' => array_map(static fn (Asset $item): array => $item->toArray(), $this->assets),
            'liabilities' => array_map(static fn (Liability $item): array => $item->toArray(), $this->liabilities),
            'scheduledEvents' => array_map(static fn (ScheduledEvent $item): array => $item->toArray(), $this->scheduledEvents),
            'housing' => $this->housing->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'memberCount', 'dependentCount', 'borrowerProfiles', 'incomeSources',
            'regularLivingExpensesCents', 'expenditureBasis', 'otherRecurringExpensesCents',
            'existingMonthlySavingsCents', 'currentInvestmentContributionsCents',
            'liquidCashCents', 'emergencyReserveCents', 'incomeGrowth', 'expenseGrowth',
            'inflation', 'childcareExpensesCents', 'maintenanceObligationsCents',
            'expectedRetirementIncomeCents', 'assets', 'liabilities', 'scheduledEvents', 'housing',
        ]);
        return new self(
            memberCount: CanonicalCodec::scalar($data['memberCount']),
            dependentCount: CanonicalCodec::scalar($data['dependentCount']),
            borrowerProfiles: self::fromList($data['borrowerProfiles'], BorrowerProfile::class),
            incomeSources: self::fromList($data['incomeSources'], IncomeSource::class),
            regularLivingExpensesCents: CanonicalCodec::money($data['regularLivingExpensesCents']),
            expenditureBasis: CanonicalCodec::scalar($data['expenditureBasis']),
            otherRecurringExpensesCents: CanonicalCodec::money($data['otherRecurringExpensesCents']),
            existingMonthlySavingsCents: CanonicalCodec::money($data['existingMonthlySavingsCents']),
            currentInvestmentContributionsCents: CanonicalCodec::money($data['currentInvestmentContributionsCents']),
            liquidCashCents: CanonicalCodec::money($data['liquidCashCents']),
            emergencyReserveCents: CanonicalCodec::money($data['emergencyReserveCents']),
            incomeGrowth: CanonicalCodec::scalar($data['incomeGrowth']),
            expenseGrowth: CanonicalCodec::scalar($data['expenseGrowth']),
            inflation: CanonicalCodec::scalar($data['inflation']),
            childcareExpensesCents: CanonicalCodec::money($data['childcareExpensesCents']),
            maintenanceObligationsCents: CanonicalCodec::money($data['maintenanceObligationsCents']),
            expectedRetirementIncomeCents: CanonicalCodec::money($data['expectedRetirementIncomeCents']),
            assets: self::fromList($data['assets'], Asset::class),
            liabilities: self::fromList($data['liabilities'], Liability::class),
            scheduledEvents: self::fromList($data['scheduledEvents'], ScheduledEvent::class),
            housing: HousingSituation::fromArray(self::object($data['housing'])),
        );
    }

    /** @return list<MoneyInput> */
    private function moneyInputs(): array
    {
        return [
            $this->regularLivingExpensesCents, $this->otherRecurringExpensesCents,
            $this->existingMonthlySavingsCents, $this->currentInvestmentContributionsCents,
            $this->liquidCashCents, $this->emergencyReserveCents,
            $this->childcareExpensesCents, $this->maintenanceObligationsCents,
            $this->expectedRetirementIncomeCents,
        ];
    }

    private function assertTypes(): void
    {
        foreach ($this->borrowerProfiles as $item) {
            if (!$item instanceof BorrowerProfile) {
                throw new \InvalidArgumentException('Invalid borrower profile collection');
            }
        }
        foreach ($this->incomeSources as $item) {
            if (!$item instanceof IncomeSource) {
                throw new \InvalidArgumentException('Invalid income source collection');
            }
        }
        foreach ($this->assets as $item) {
            if (!$item instanceof Asset) {
                throw new \InvalidArgumentException('Invalid asset collection');
            }
        }
        foreach ($this->liabilities as $item) {
            if (!$item instanceof Liability) {
                throw new \InvalidArgumentException('Invalid liability collection');
            }
        }
        foreach ($this->scheduledEvents as $item) {
            if (!$item instanceof ScheduledEvent) {
                throw new \InvalidArgumentException('Invalid scheduled event collection');
            }
        }
    }

    /** @param list<object> $items */
    private function assertUniqueIds(array $items): void
    {
        $seen = [];
        foreach ($items as $item) {
            $id = $item->id;
            if (isset($seen[$id])) {
                throw new \InvalidArgumentException('Duplicate technical identifier');
            }
            $seen[$id] = true;
        }
    }

    private function assertEventReferences(): void
    {
        $referenceable = [];
        foreach ([$this->borrowerProfiles, $this->incomeSources, $this->assets, $this->liabilities] as $items) {
            foreach ($items as $item) {
                if (isset($referenceable[$item->id])) {
                    throw new \InvalidArgumentException('Ambiguous technical identifier');
                }
                $referenceable[$item->id] = true;
            }
        }
        foreach ($this->scheduledEvents as $event) {
            $relatedId = CanonicalCodec::knownString($event->relatedEntityId);
            if ($relatedId !== null && !isset($referenceable[$relatedId])) {
                throw new \InvalidArgumentException('Scheduled event reference is unknown');
            }
        }
    }

    /** @param class-string $class @return list<object> */
    private static function fromList(mixed $value, string $class): array
    {
        $result = [];
        foreach (CanonicalCodec::list($value) as $item) {
            $result[] = $class::fromArray(self::object($item));
        }
        return $result;
    }

    /** @return array<array-key, mixed> */
    private static function object(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Canonical nested object must be an array');
        }
        return $value;
    }
}
