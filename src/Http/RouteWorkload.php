<?php
declare(strict_types=1);

namespace OpenWealth\Http;

/**
 * Matched-route workload metadata (fix round 2, ADR-0011).
 *
 * Route classification comes ONLY from this explicit per-route metadata,
 * never from path patterns or method heuristics. Router::add() accepts an
 * optional RouteWorkload; routes registered without one default to
 * non-calculation for backward compatibility, and unknown routes never
 * reach classification at all (routing returns 404/405 first).
 *
 * - nonCalculation(): the route carries no calculation work; descriptor
 *   validation is skipped (counter admission still applies to every request).
 * - calculation($extractor): the route declares a fail-closed work-descriptor
 *   extractor; a request whose required descriptor is absent is rejected
 *   (422) — on ANY method, including safe ones, so Task 8 session-resident
 *   GET simulations can be bounded.
 */
final class RouteWorkload
{
    private function __construct(private readonly ?WorkDescriptorExtractor $extractor)
    {
    }

    public static function nonCalculation(): self
    {
        return new self(null);
    }

    public static function calculation(WorkDescriptorExtractor $extractor): self
    {
        return new self($extractor);
    }

    public function isCalculation(): bool
    {
        return $this->extractor !== null;
    }

    public function extractor(): ?WorkDescriptorExtractor
    {
        return $this->extractor;
    }
}
