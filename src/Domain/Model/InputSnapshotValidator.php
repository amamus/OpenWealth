<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Property\Acquisition;
use OpenWealth\Domain\Property\AcquisitionConflictException;
use OpenWealth\Domain\Property\AcquisitionDerivation;

/** Single server-side canonical schema and cross-field validator. */
final class InputSnapshotValidator
{
    /** @var list<ValidationIssue> */
    private array $issues = [];
    private int $errors = 0;

    public function __construct(
        private readonly InputLimits $limits,
        private readonly AcquisitionDerivation $acquisitionDerivation,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public function validate(array $data): ValidationResult
    {
        $this->issues = [];
        $this->errors = 0;

        if ($this->countItems($data) > $this->limits->maxTotalItems) {
            $this->addError('input', 'total_items_out_of_range');
            return new ValidationResult($this->issues);
        }

        $this->validateRoot($data);
        if ($this->errors === 0) {
            $this->validateCrossFields($data);
        }
        if ($this->errors === 0) {
            $this->validateAcquisitionDerivation($data);
        }
        if ($this->errors === 0) {
            $this->validateRestoration($data);
        }
        return new ValidationResult($this->issues);
    }

    /** @param array<array-key, mixed> $data */
    private function validateRoot(array $data): void
    {
        $this->exactKeys($data, '', [
            'schemaVersion', 'effectiveDate', 'household',
            'properties', 'acquisition', 'portfolios',
        ]);
        $this->validateSchemaVersion($data);

        if (array_key_exists('effectiveDate', $data)) {
            $this->validateProvenanced($data['effectiveDate'], 'effectiveDate', [
                'kind' => 'scalar',
                'type' => 'date',
                'allowNotApplicable' => false,
            ]);
        }
        if (array_key_exists('household', $data)) {
            $this->validateObject($data['household'], 'household', InputSchema::household());
        }
        if (array_key_exists('properties', $data)) {
            $this->validateList($data['properties'], 'properties', InputSchema::property());
        }
        if (array_key_exists('acquisition', $data)) {
            $this->validateAcquisitionInput($data['acquisition']);
        }
        if (array_key_exists('portfolios', $data)) {
            $this->validateList($data['portfolios'], 'portfolios', InputSchema::portfolio());
        }
    }

    /** @param array<array-key, mixed> $data */
    private function validateSchemaVersion(array $data): void
    {
        if (!array_key_exists('schemaVersion', $data)) {
            return;
        }
        $version = $data['schemaVersion'];
        if (!is_int($version)) {
            $this->addError('schemaVersion', 'invalid_type');
            return;
        }
        if ($version !== SchemaVersion::INPUT_SCHEMA_VERSION) {
            $this->addError('schemaVersion', 'unsupported');
        }
    }

    /** @param array<string, array<string, mixed>> $schema */
    private function validateObject(mixed $raw, string $path, array $schema): void
    {
        if (!is_array($raw)) {
            $this->addError($path, 'invalid_type');
            return;
        }
        $this->exactKeys($raw, $path, array_keys($schema));
        foreach ($schema as $key => $rule) {
            if (array_key_exists($key, $raw)) {
                $this->validateField($raw[$key], $this->join($path, $key), $rule);
            }
        }
    }

    /** @param array<string, mixed> $rule */
    private function validateField(mixed $raw, string $path, array $rule): void
    {
        switch ($rule['kind']) {
            case 'money':
            case 'scalar':
                $this->validateProvenanced($raw, $path, $rule);
                return;
            case 'id':
                $this->validateId($raw, $path);
                return;
            case 'nullable_string':
                if ($raw === null) {
                    return;
                }
                if (!is_string($raw)) {
                    $this->addError($path, 'invalid_type');
                    return;
                }
                if (isset($rule['maxLength']) && strlen($raw) > $rule['maxLength']) {
                    $this->addError($path, 'out_of_range');
                }
                return;
            case 'object':
                $this->validateObject($raw, $path, $rule['schema']);
                return;
            case 'list':
                $this->validateList($raw, $path, $rule['schema']);
                return;
            default:
                throw new \LogicException('Unknown canonical schema rule');
        }
    }

    /** @param array<string, array<string, mixed>> $schema */
    private function validateList(mixed $raw, string $path, array $schema): void
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            $this->addError($path, 'invalid_type');
            return;
        }
        if (count($raw) > $this->limits->maxItemsPerCollection) {
            $this->addError($path, 'too_many_items');
            return;
        }

        $seen = [];
        foreach ($raw as $index => $item) {
            $itemPath = $path . '[' . $index . ']';
            if (is_array($item) && isset($item['id']) && is_string($item['id'])) {
                $id = $item['id'];
                if (isset($seen[$id])) {
                    $this->addError($itemPath . '.id', 'duplicate_id');
                } else {
                    $seen[$id] = true;
                }
            }
            $this->validateObject($item, $itemPath, $schema);
        }
    }

    /** @param array<string, mixed> $rule */
    private function validateProvenanced(mixed $raw, string $path, array $rule): void
    {
        if (!is_array($raw)) {
            $this->addError($path, 'invalid_type');
            return;
        }
        if (!$this->exactKeys($raw, $path, ['value', 'provenance'])) {
            return;
        }

        $rawProvenance = $raw['provenance'];
        if (!is_string($rawProvenance) || Provenance::tryFrom($rawProvenance) === null) {
            $this->addError($path . '.provenance', 'invalid_provenance');
            return;
        }
        $provenance = Provenance::from($rawProvenance);
        $value = $raw['value'];

        if ($provenance->allowsValue() && $value === null) {
            $this->addError($path, 'value_mismatch');
            return;
        }
        if (!$provenance->allowsValue() && $value !== null) {
            $this->addError($path, 'value_mismatch');
            return;
        }
        if ($provenance === Provenance::Unknown) {
            if ($rule['material'] ?? true) {
                $this->addMissing($path, 'unknown');
            }
            return;
        }
        if ($provenance === Provenance::NotApplicable) {
            if (!($rule['allowNotApplicable'] ?? true)) {
                $this->addError($path, 'not_applicable');
            }
            return;
        }
        $this->validateKnownValue($value, $path, $rule);
    }

    /** @param array<string, mixed> $rule */
    private function validateKnownValue(mixed $value, string $path, array $rule): void
    {
        if ($rule['kind'] === 'money') {
            if (!is_int($value)) {
                $this->addError($path, 'invalid_type');
                return;
            }
            if ($value < -MonetaryMath::MAX_CENTS || $value > MonetaryMath::MAX_CENTS) {
                $this->addError($path, 'out_of_range');
                return;
            }
            $this->validateRange($value, $path, $rule);
            return;
        }

        $type = $rule['type'];
        $valid = match ($type) {
            'int' => is_int($value),
            'float' => is_float($value),
            'string', 'date' => is_string($value),
            default => throw new \LogicException('Unknown canonical scalar type'),
        };
        if (!$valid) {
            $this->addError($path, 'invalid_type');
            return;
        }
        if ($type === 'float' && !is_finite($value)) {
            $this->addError($path, 'out_of_range');
            return;
        }
        if ($type === 'date' && !$this->isDate($value)) {
            $this->addError($path, 'invalid_date');
            return;
        }
        if (isset($rule['values']) && !in_array($value, $rule['values'], true)) {
            $this->addError($path, 'invalid_value');
            return;
        }
        if (($rule['pattern'] ?? null) === 'token' && preg_match('/^[a-z][a-z0-9_]*$/D', $value) !== 1) {
            $this->addError($path, 'invalid_value');
            return;
        }
        if (($rule['pattern'] ?? null) === 'id' && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $value) !== 1) {
            $this->addError($path, 'invalid_value');
            return;
        }
        if ($type === 'int' || $type === 'float') {
            $this->validateRange($value, $path, $rule);
        }
    }

    /** @param array<string, mixed> $rule */
    private function validateRange(int|float $value, string $path, array $rule): void
    {
        if (
            (isset($rule['min']) && $value < $rule['min'])
            || (isset($rule['max']) && $value > $rule['max'])
            || (isset($rule['minExclusive']) && $value <= $rule['minExclusive'])
            || (isset($rule['maxExclusive']) && $value >= $rule['maxExclusive'])
        ) {
            $this->addError($path, 'out_of_range');
        }
    }

    private function validateId(mixed $value, string $path): void
    {
        if (!is_string($value)) {
            $this->addError($path, 'invalid_type');
            return;
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $value) !== 1) {
            $this->addError($path, 'invalid_value');
        }
    }

    private function validateAcquisitionInput(mixed $raw): void
    {
        if (!is_array($raw)) {
            $this->addError('acquisition', 'invalid_type');
            return;
        }
        if (!$this->exactKeys($raw, 'acquisition', ['value', 'provenance'])) {
            return;
        }
        $rawProvenance = $raw['provenance'];
        if (!is_string($rawProvenance) || Provenance::tryFrom($rawProvenance) === null) {
            $this->addError('acquisition.provenance', 'invalid_provenance');
            return;
        }
        $provenance = Provenance::from($rawProvenance);
        $value = $raw['value'];

        if ($provenance->allowsValue()) {
            if ($value === null) {
                $this->addError('acquisition', 'value_mismatch');
                return;
            }
            if (!is_array($value)) {
                $this->addError('acquisition.value', 'invalid_type');
                return;
            }
            $this->validateObject($value, 'acquisition.value', InputSchema::acquisition());
            return;
        }
        if ($value !== null) {
            $this->addError('acquisition', 'value_mismatch');
            return;
        }
        if ($provenance === Provenance::Unknown) {
            $this->addMissing('acquisition', 'unknown');
        }
    }

    /** @param array<array-key, mixed> $data */
    private function validateCrossFields(array $data): void
    {
        if (isset($data['household']) && is_array($data['household'])) {
            $this->validateHouseholdCrossFields($data['household']);
        }
        if (isset($data['properties']) && is_array($data['properties'])) {
            $this->validatePropertyCrossFields($data['properties']);
        }
        if (isset($data['portfolios']) && is_array($data['portfolios'])) {
            $this->validatePortfolioCrossFields($data['portfolios']);
        }
        if (isset($data['acquisition']) && is_array($data['acquisition'])) {
            $this->validateAcquisitionCrossFields($data['acquisition']);
        }
    }

    /** @param array<array-key, mixed> $household */
    private function validateHouseholdCrossFields(array $household): void
    {
        $basis = $this->fieldValue($household, 'expenditureBasis');
        $amount = $this->fieldValue($household, 'regularLivingExpensesCents');
        if (
            $basis === 'derived_assumption'
            && is_int($amount)
            && $this->fieldProvenance($household, 'regularLivingExpensesCents') !== 'estimated'
        ) {
            $this->addError('household.regularLivingExpensesCents', 'cross_field_invariant');
        }

        $references = [];
        foreach (['borrowerProfiles', 'incomeSources', 'assets', 'liabilities'] as $group) {
            if (!isset($household[$group]) || !is_array($household[$group])) {
                continue;
            }
            foreach ($household[$group] as $index => $item) {
                if (!is_array($item) || !isset($item['id']) || !is_string($item['id'])) {
                    continue;
                }
                $id = $item['id'];
                if (isset($references[$id])) {
                    $this->addError("household.{$group}[{$index}].id", 'duplicate_id');
                } else {
                    $references[$id] = true;
                }
            }
        }
        if (isset($household['scheduledEvents']) && is_array($household['scheduledEvents'])) {
            foreach ($household['scheduledEvents'] as $index => $event) {
                if (!is_array($event)) {
                    continue;
                }
                $related = $this->fieldValue($event, 'relatedEntityId');
                if (is_string($related) && !isset($references[$related])) {
                    $this->addError(
                        "household.scheduledEvents[{$index}].relatedEntityId",
                        'invalid_reference'
                    );
                }
            }
        }
        if (isset($household['housing']) && is_array($household['housing'])) {
            $this->validateSum(
                $household['housing'],
                'baseRentCents',
                'utilityChargesCents',
                'totalRentCents',
                'household.housing'
            );
        }
    }

    /** @param array<array-key, mixed> $properties */
    private function validatePropertyCrossFields(array $properties): void
    {
        foreach ($properties as $index => $property) {
            if (!is_array($property)) {
                continue;
            }
            $path = "properties[{$index}]";
            $propertyId = $property['id'] ?? null;
            if (isset($property['mortgages']) && is_array($property['mortgages'])) {
                foreach ($property['mortgages'] as $mortgageIndex => $mortgage) {
                    if (!is_array($mortgage)) {
                        continue;
                    }
                    $mortgagePath = "{$path}.mortgages[{$mortgageIndex}]";
                    $reference = $mortgage['propertyId'] ?? null;
                    if (is_string($propertyId) && is_string($reference) && $reference !== $propertyId) {
                        $this->addError($mortgagePath . '.propertyId', 'invalid_reference');
                    }
                    $start = $this->fieldValue($mortgage, 'fixationStartDate');
                    $end = $this->fieldValue($mortgage, 'fixationEndDate');
                    if (is_string($start) && is_string($end) && $end < $start) {
                        $this->addError($mortgagePath . '.fixationEndDate', 'cross_field_invariant');
                    }
                    $residual = $this->fieldValue($mortgage, 'residualDebtCents');
                    $residualDate = $this->fieldValue($mortgage, 'residualDebtDate');
                    if (
                        is_int($residual)
                        && $residualDate === null
                        && $this->fieldProvenance($mortgage, 'residualDebtDate') !== 'unknown'
                    ) {
                        $this->addError($mortgagePath . '.residualDebtDate', 'cross_field_invariant');
                    }
                }
            }
            if (isset($property['rental']) && is_array($property['rental'])) {
                $this->validateSum(
                    $property['rental'],
                    'baseRentalIncomeCents',
                    'tenantUtilityPaymentsCents',
                    'totalRentalIncomeCents',
                    $path . '.rental'
                );
            }
        }
    }

    /** @param array<array-key, mixed> $portfolios */
    private function validatePortfolioCrossFields(array $portfolios): void
    {
        foreach ($portfolios as $index => $portfolio) {
            if (!is_array($portfolio)) {
                continue;
            }
            $path = "portfolios[{$index}]";
            $basis = $this->fieldValue($portfolio, 'returnBasis');
            $return = $this->fieldValue($portfolio, 'annualReturn');
            if ($basis === 'effective' && is_float($return) && $return <= -1.0) {
                $this->addError($path . '.annualReturn', 'out_of_range');
            }

            if (isset($portfolio['contributions']) && is_array($portfolio['contributions'])) {
                foreach ($portfolio['contributions'] as $contributionIndex => $contribution) {
                    if (!is_array($contribution)) {
                        continue;
                    }
                    $start = $this->fieldValue($contribution, 'pauseStartDate');
                    $end = $this->fieldValue($contribution, 'pauseEndDate');
                    if (is_string($start) && is_string($end) && $end < $start) {
                        $this->addError(
                            "{$path}.contributions[{$contributionIndex}].pauseEndDate",
                            'cross_field_invariant'
                        );
                    }
                }
            }
            if (isset($portfolio['withdrawals']) && is_array($portfolio['withdrawals'])) {
                foreach ($portfolio['withdrawals'] as $withdrawalIndex => $withdrawal) {
                    if (!is_array($withdrawal)) {
                        continue;
                    }
                    $start = $this->fieldValue($withdrawal, 'effectiveDate');
                    $end = $this->fieldValue($withdrawal, 'endDate');
                    if (is_string($start) && is_string($end) && $end < $start) {
                        $this->addError(
                            "{$path}.withdrawals[{$withdrawalIndex}].endDate",
                            'cross_field_invariant'
                        );
                    }
                }
            }
        }
    }

    /** @param array<array-key, mixed> $input */
    private function validateAcquisitionCrossFields(array $input): void
    {
        if (!isset($input['value']) || !is_array($input['value'])) {
            return;
        }
        $acquisition = $input['value'];
        $source = $this->fieldValue($acquisition, 'sourceDirection');
        $price = $this->fieldValue($acquisition, 'purchasePriceCents');
        $budget = $this->fieldValue($acquisition, 'totalBudgetCents');
        $priceProvenance = $this->fieldProvenance($acquisition, 'purchasePriceCents');
        $budgetProvenance = $this->fieldProvenance($acquisition, 'totalBudgetCents');

        if ($source === 'purchase_price' && !is_int($price) && $priceProvenance !== 'unknown') {
            $this->addError('acquisition.value.sourceDirection', 'cross_field_invariant');
        }
        if ($source === 'total_budget' && !is_int($budget) && $budgetProvenance !== 'unknown') {
            $this->addError('acquisition.value.sourceDirection', 'cross_field_invariant');
        }
        if ($source === 'purchase_price' && $budgetProvenance === 'not_applicable') {
            $this->addError('acquisition.value.totalBudgetCents', 'cross_field_invariant');
        }
        if ($source === 'total_budget' && $priceProvenance === 'not_applicable') {
            $this->addError('acquisition.value.purchasePriceCents', 'cross_field_invariant');
        }
        if (
            $source === 'both'
            && ((!is_int($price) && $priceProvenance !== 'unknown')
                || (!is_int($budget) && $budgetProvenance !== 'unknown'))
        ) {
            $this->addError('acquisition.value.sourceDirection', 'cross_field_invariant');
        }

        $basis = $this->fieldValue($acquisition, 'costBasis');
        $rate = $this->fieldValue($acquisition, 'transactionCostRate');
        $rateProvenance = $this->fieldProvenance($acquisition, 'transactionCostRate');
        if ($basis === 'itemised_fixed_cents' && is_float($rate)) {
            $this->addError('acquisition.value.costBasis', 'cross_field_invariant');
        }
        if ($basis === 'aggregate_rate') {
            if (!is_float($rate) && $rateProvenance !== 'unknown') {
                $this->addError('acquisition.value.costBasis', 'cross_field_invariant');
            }
            foreach (self::itemisedCostFields() as $field) {
                if (is_int($this->fieldValue($acquisition, $field))) {
                    $this->addError('acquisition.value.costBasis', 'cross_field_invariant');
                    break;
                }
            }
        }
    }

    /** @param array<array-key, mixed> $data */
    private function validateAcquisitionDerivation(array $data): void
    {
        if ($this->hasIssuesAtPrefix('acquisition')) {
            return;
        }
        $input = $data['acquisition'] ?? null;
        if (!is_array($input) || !isset($input['value']) || !is_array($input['value'])) {
            return;
        }
        if (!in_array($input['provenance'] ?? null, ['confirmed', 'estimated'], true)) {
            return;
        }

        try {
            $this->acquisitionDerivation->derive(Acquisition::fromArray($input['value']));
        } catch (AcquisitionConflictException) {
            $source = $this->fieldValue($input['value'], 'sourceDirection');
            $target = $source === 'total_budget' ? 'purchasePriceCents' : 'totalBudgetCents';
            $this->addError('acquisition.value.' . $target, 'cross_field_invariant');
        } catch (IncompleteInputException) {
            $this->addMissing('acquisition.value', 'incomplete');
        } catch (\OverflowException) {
            $this->addError('acquisition.value', 'out_of_range');
        } catch (\InvalidArgumentException) {
            $this->addError('acquisition.value', 'cross_field_invariant');
        }
    }

    /** @param array<array-key, mixed> $data */
    private function validateRestoration(array $data): void
    {
        try {
            InputSnapshot::fromArray($data);
        } catch (\OverflowException) {
            $this->addError('input', 'out_of_range');
        } catch (\InvalidArgumentException) {
            $this->addError('input', 'cross_field_invariant');
        }
    }

    /** @param array<array-key, mixed> $object */
    private function validateSum(
        array $object,
        string $leftField,
        string $rightField,
        string $totalField,
        string $path
    ): void {
        $left = $this->fieldValue($object, $leftField);
        $right = $this->fieldValue($object, $rightField);
        $total = $this->fieldValue($object, $totalField);
        if (!is_int($left) || !is_int($right) || !is_int($total)) {
            return;
        }
        try {
            $expected = MonetaryMath::add($left, $right);
        } catch (\OverflowException) {
            $this->addError($path . '.' . $totalField, 'out_of_range');
            return;
        }
        if ($total !== $expected) {
            $this->addError($path . '.' . $totalField, 'cross_field_invariant');
        }
    }

    /** @param array<array-key, mixed> $object */
    private function fieldValue(array $object, string $field): mixed
    {
        if (!isset($object[$field]) || !is_array($object[$field])) {
            return null;
        }
        return $object[$field]['value'] ?? null;
    }

    /** @param array<array-key, mixed> $object */
    private function fieldProvenance(array $object, string $field): ?string
    {
        if (!isset($object[$field]) || !is_array($object[$field])) {
            return null;
        }
        $provenance = $object[$field]['provenance'] ?? null;
        return is_string($provenance) ? $provenance : null;
    }

    /** @return list<string> */
    private static function itemisedCostFields(): array
    {
        return [
            'transferTaxCents', 'notaryCostsCents', 'landRegistryCostsCents',
            'brokerFeesCents', 'renovationExpensesCents', 'constructionCostsCents',
            'contingencyReservesCents', 'otherAcquisitionCostsCents',
        ];
    }

    /** @param array<array-key, mixed> $data */
    private function countItems(array $data): int
    {
        $total = 0;
        $household = $data['household'] ?? null;
        if (is_array($household)) {
            foreach (['borrowerProfiles', 'incomeSources', 'assets', 'liabilities', 'scheduledEvents'] as $group) {
                if (isset($household[$group]) && is_array($household[$group])) {
                    $total += count($household[$group]);
                }
            }
        }
        $properties = $data['properties'] ?? null;
        if (is_array($properties)) {
            foreach ($properties as $property) {
                $total++;
                if (!is_array($property)) {
                    continue;
                }
                foreach (['taxCashFlows', 'mortgages'] as $group) {
                    if (isset($property[$group]) && is_array($property[$group])) {
                        $total += count($property[$group]);
                    }
                }
            }
        }
        $portfolios = $data['portfolios'] ?? null;
        if (is_array($portfolios)) {
            foreach ($portfolios as $portfolio) {
                $total++;
                if (!is_array($portfolio)) {
                    continue;
                }
                foreach (['contributions', 'withdrawals'] as $group) {
                    if (isset($portfolio[$group]) && is_array($portfolio[$group])) {
                        $total += count($portfolio[$group]);
                    }
                }
            }
        }
        $acquisition = $data['acquisition'] ?? null;
        if (is_array($acquisition) && isset($acquisition['value']) && is_array($acquisition['value'])) {
            $total++;
        }
        return $total;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $expected
     */
    private function exactKeys(array $data, string $path, array $expected): bool
    {
        $valid = true;
        foreach ($expected as $key) {
            if (!array_key_exists($key, $data)) {
                $this->addError($this->join($path, $key), 'required');
                $valid = false;
            }
        }
        foreach (array_keys($data) as $key) {
            if (!in_array($key, $expected, true)) {
                $this->addUnknownKey($path);
                $valid = false;
            }
        }
        return $valid;
    }

    private function join(string $path, string $key): string
    {
        return $path === '' ? $key : $path . '.' . $key;
    }

    private function hasIssuesAtPrefix(string $prefix): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->fieldPath === $prefix || str_starts_with($issue->fieldPath, $prefix . '.')) {
                return true;
            }
        }
        return false;
    }

    private function addError(string $path, string $reason): void
    {
        $normalizedPath = $path === '' ? 'input' : $path;
        $this->issues[] = new ValidationIssue(
            $normalizedPath,
            $this->code($normalizedPath, $reason),
            ValidationSeverity::Error
        );
        $this->errors++;
    }

    private function addMissing(string $path, string $reason): void
    {
        $normalizedPath = $path === '' ? 'input' : $path;
        $this->issues[] = new ValidationIssue(
            $normalizedPath,
            $this->code($normalizedPath, $reason),
            ValidationSeverity::MissingInformation
        );
    }

    private function addUnknownKey(string $path): void
    {
        $this->issues[] = new ValidationIssue(
            $path === '' ? 'input' : $path,
            'validation.input.unknown_key',
            ValidationSeverity::Error
        );
        $this->errors++;
    }

    private function code(string $path, string $reason): string
    {
        $path = preg_replace('/\[\d+\]/', '', $path) ?? $path;
        $segments = explode('.', $path);
        $normalized = array_map(
            static function (string $segment): string {
                $snake = preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $segment) ?? $segment;
                return strtolower($snake);
            },
            $segments
        );
        return 'validation.' . implode('.', $normalized) . '.' . $reason;
    }

    private function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value;
    }
}
