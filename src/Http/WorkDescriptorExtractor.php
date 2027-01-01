<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Work-descriptor extractor for calculation routes (fix round 2, ADR-0011).
 *
 * Integration boundary between routing and workload bounds validation: a
 * calculation route declares an extractor that maps the matched request to
 * the list of work descriptors the bounds validator checks. Task 1 defines
 * ONLY this boundary and ships no production calculation route; Tasks 4/8
 * must supply and test the actual canonical descriptor extractor on every
 * calculation method (including session-resident GET simulations).
 *
 * Implementations must not perform engine work; they only locate and shape
 * input. Returning null means the required descriptor is absent — the
 * validator fails closed (422) rather than skipping work bounds.
 */
interface WorkDescriptorExtractor
{
    /**
     * @return list<array<string, mixed>>|null list of work descriptors
     *   (bounds shape: term_months, annual_rate, amounts, dates, items,
     *   events), or null when the required descriptor is absent
     */
    public function extract(Request $request): ?array;
}
