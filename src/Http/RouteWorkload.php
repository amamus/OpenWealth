<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Matched-route workload metadata (fix round 2, ADR-0011; fail-closed
 * unclassified default added in fix round 3, Risk B / ADR-0011 amendment).
 *
 * Route classification comes ONLY from this explicit per-route metadata,
 * never from path patterns or method heuristics. Router::add() accepts an
 * optional RouteWorkload; routes registered WITHOUT one default to
 * UNCLASSIFIED — a distinct state that the production validation hook
 * rejects before the controller on every method, so omitted metadata can
 * never silently disable work-bound validation (fix round 3, Risk B).
 * Unknown routes never reach classification at all (routing returns
 * 404/405 first).
 *
 * - unclassified():  omitted metadata; the production
 *   WorkloadDescriptorValidator rejects it (422) on ANY method with zero
 *   controller calls. Legacy DIRECT Router dispatch without the production
 *   hook remains compatible (the handler runs) — the kernel always wires
 *   the hook, so this cannot weaken the kernel.
 * - nonCalculation(): explicit declaration that the route carries no
 *   calculation work; descriptor validation is skipped (counter admission
 *   still applies to every request).
 * - calculation($extractor): the route declares a fail-closed work-descriptor
 *   extractor; a request whose required descriptor is absent is rejected
 *   (422) — on ANY method, including safe ones, so Task 8 session-resident
 *   GET simulations can be bounded.
 */
final class RouteWorkload
{
    private const CLASS_UNCLASSIFIED = 'unclassified';
    private const CLASS_NON_CALCULATION = 'non_calculation';
    private const CLASS_CALCULATION = 'calculation';

    private function __construct(
        private readonly string $classification,
        private readonly ?WorkDescriptorExtractor $extractor = null,
    ) {
    }

    public static function unclassified(): self
    {
        return new self(self::CLASS_UNCLASSIFIED);
    }

    public static function nonCalculation(): self
    {
        return new self(self::CLASS_NON_CALCULATION);
    }

    public static function calculation(WorkDescriptorExtractor $extractor): self
    {
        return new self(self::CLASS_CALCULATION, $extractor);
    }

    public function isUnclassified(): bool
    {
        return $this->classification === self::CLASS_UNCLASSIFIED;
    }

    public function isCalculation(): bool
    {
        return $this->classification === self::CLASS_CALCULATION;
    }

    public function extractor(): ?WorkDescriptorExtractor
    {
        return $this->extractor;
    }
}
