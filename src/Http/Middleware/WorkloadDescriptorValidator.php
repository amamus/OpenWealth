<?php
declare(strict_types=1);

namespace OpenWealth\Http\Middleware;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Http\ErrorResponse;
use OpenWealth\Http\Request;
use OpenWealth\Http\Response;
use OpenWealth\Http\RouteWorkload;
use OpenWealth\Infrastructure\I18n\Translator;

/**
 * Calculation work-bounds validation against explicit matched-route metadata
 * (fix round 2, Important 1/6 — ADR-0011).
 *
 * Separate from every-request counter admission (WorkloadLimitMiddleware)
 * and from routing: the router matches first (404/405 before any
 * validation), then passes the MATCHED route's RouteWorkload metadata to the
 * before-handler hook, which invokes this validator before CSRF and the
 * controller. Unknown routes never reach validation and are never classified.
 *
 * Non-calculation routes skip validation. Calculation routes FAIL CLOSED:
 * a missing/empty required work descriptor is rejected 422 on ANY method —
 * safe methods are not automatically exempt, so Task 8 session-resident GET
 * simulations can be bounded. UNCLASSIFIED routes (metadata omitted at
 * registration) are rejected 422 on ANY method before CSRF and the
 * controller — omitted metadata never silently disables validation
 * (fix round 3, Risk B / ADR-0011 amendment). Within a present descriptor
 * list, amounts stay inside the MonetaryMath cent envelope, rates are finite
 * and within the configured absolute ceiling, dates are valid ISO calendar
 * dates, terms and item counts are integers within the configured bounds,
 * and the total descriptor x month x item work is computed with checked
 * integer arithmetic before any allocation.
 *
 * Task 1 ships no production calculation route; Tasks 4/8 supply the
 * canonical WorkDescriptorExtractor on every calculation method (ADR-0011).
 * This validator checks WORK BOUNDS only — canonical schema validation
 * (unknown input keys etc.) belongs to the Task 4 input model.
 */
final class WorkloadDescriptorValidator
{
    private const DESCRIPTOR_KEYS = ['term_months', 'annual_rate', 'amounts', 'dates', 'items', 'events'];

    private readonly float $maxAbsRate;
    private readonly int $maxTermMonths;
    private readonly int $maxEventItems;
    private readonly int $maxScenarios;
    private readonly int $maxTotalUnits;

    /** @param array<string, mixed> $config full application config (uses the 'workload' section) */
    public function __construct(array $config, private readonly ?Translator $translator = null)
    {
        $workload = $config['workload'] ?? [];
        if (!is_array($workload)) {
            throw new \InvalidArgumentException('workload config section must be an array');
        }
        $maxAbsRate = $workload['max_abs_rate'] ?? 100.0;
        if ((!is_int($maxAbsRate) && !is_float($maxAbsRate)) || !is_finite((float)$maxAbsRate) || (float)$maxAbsRate <= 0.0) {
            throw new \InvalidArgumentException('workload.max_abs_rate must be a positive finite number');
        }
        $this->maxAbsRate = (float)$maxAbsRate;
        $this->maxTermMonths = self::positiveInt($workload['max_term_months'] ?? 600, 'workload.max_term_months');
        $this->maxEventItems = self::positiveInt($workload['max_event_items'] ?? 1000, 'workload.max_event_items');
        $this->maxScenarios = self::positiveInt($workload['max_scenarios'] ?? 20, 'workload.max_scenarios');
        $this->maxTotalUnits = self::positiveInt($workload['max_total_units'] ?? 1000000, 'workload.max_total_units');
    }

    /**
     * Validate the matched route's work descriptor. Returns a localized 422
     * response on violation, or null when the request may proceed.
     */
    public function validate(Request $request, RouteWorkload $workload): ?Response
    {
        if ($workload->isUnclassified()) {
            // Fail closed (fix round 3, Risk B / ADR-0011 amendment): omitted
            // route metadata must never silently disable work-bound
            // validation. Rejected on EVERY method, before CSRF and the
            // controller, with zero controller calls.
            return ErrorResponse::localized(422, 'workload.unclassified_route', $this->translator);
        }
        if (!$workload->isCalculation()) {
            return null;
        }

        $descriptors = $workload->extractor()->extract($request);
        if (!is_array($descriptors) || $descriptors === []) {
            // Fail closed: a calculation route missing its required descriptor.
            return ErrorResponse::localized(422, 'workload.invalid_calculation', $this->translator);
        }
        if (count($descriptors) > $this->maxScenarios) {
            return ErrorResponse::localized(422, 'workload.too_many_scenarios', $this->translator);
        }

        $totalWork = 0;
        foreach ($descriptors as $descriptor) {
            if (!is_array($descriptor)) {
                return ErrorResponse::localized(422, 'workload.invalid_calculation', $this->translator);
            }
            foreach (array_keys($descriptor) as $key) {
                if (!in_array($key, self::DESCRIPTOR_KEYS, true)) {
                    return ErrorResponse::localized(422, 'workload.invalid_calculation', $this->translator);
                }
            }
            $violation = $this->validateDescriptor($descriptor, $totalWork);
            if ($violation !== null) {
                return ErrorResponse::localized(422, $violation, $this->translator);
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $descriptor
     */
    private function validateDescriptor(array $descriptor, int &$totalWork): ?string
    {
        $term = null;
        if (array_key_exists('term_months', $descriptor)) {
            $term = $descriptor['term_months'];
            if (!is_int($term) || $term < 1 || $term > $this->maxTermMonths) {
                return 'workload.term_out_of_range';
            }
        }

        if (array_key_exists('annual_rate', $descriptor)) {
            $rate = $descriptor['annual_rate'];
            if ((!is_int($rate) && !is_float($rate)) || !is_finite((float)$rate) || abs((float)$rate) > $this->maxAbsRate) {
                return 'workload.rate_out_of_range';
            }
        }

        if (array_key_exists('amounts', $descriptor)) {
            if (!is_array($descriptor['amounts'])) {
                return 'workload.invalid_calculation';
            }
            foreach ($descriptor['amounts'] as $amount) {
                if (!is_int($amount)) {
                    return 'workload.amount_out_of_range';
                }
                try {
                    MonetaryMath::validate($amount);
                } catch (\InvalidArgumentException) {
                    return 'workload.amount_out_of_range';
                }
            }
        }

        if (array_key_exists('dates', $descriptor)) {
            if (!is_array($descriptor['dates'])) {
                return 'workload.invalid_calculation';
            }
            foreach ($descriptor['dates'] as $date) {
                if (!$this->isValidIsoDate($date)) {
                    return 'workload.invalid_date';
                }
            }
        }

        $itemCount = 0;
        foreach (['items', 'events'] as $key) {
            if (array_key_exists($key, $descriptor)) {
                if (!is_array($descriptor[$key])) {
                    return 'workload.invalid_calculation';
                }
                $itemCount += count($descriptor[$key]);
            }
        }
        if ($itemCount > $this->maxEventItems) {
            return 'workload.too_many_items';
        }

        // Checked work arithmetic. Factors are range-checked above; the
        // guards below make overflow structurally impossible even if the
        // factor checks are ever relaxed. An absent term counts
        // conservatively as the configured maximum horizon.
        $effectiveTerm = $term ?? $this->maxTermMonths;
        if ($effectiveTerm > 0 && $itemCount > intdiv(PHP_INT_MAX, $effectiveTerm)) {
            return 'workload.work_exceeded';
        }
        $work = $effectiveTerm * $itemCount;
        if ($work > $this->maxTotalUnits - $totalWork) {
            return 'workload.work_exceeded';
        }
        $totalWork += $work;
        return null;
    }

    private function isValidIsoDate(mixed $date): bool
    {
        if (!is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return false;
        }
        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]);
    }

    private static function positiveInt(mixed $value, string $key): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new \InvalidArgumentException("{$key} must be a positive integer");
        }
        return $value;
    }
}
