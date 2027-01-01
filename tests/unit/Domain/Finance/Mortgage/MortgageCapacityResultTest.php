<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\MortgageCapacity;
use OpenWealth\Domain\Finance\Mortgage\MortgageCapacityResult;
use OpenWealth\Domain\Finance\Mortgage\MortgageEvidenceLimits;
use OpenWealth\Tests\Framework\TestCase;

final class MortgageCapacityResultTest extends TestCase
{
    public function testServiceGeneratedEvidenceCanBeReconstructedAndReplayed(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);
        $copy = $this->copy($result);

        $this->assertSame('optimal', $copy->state);
        $this->assertSame(9999999, $copy->maximumPrincipalCents);
        $this->assertSame(10000000, $copy->nextCentPrincipalCents);
        $this->assertSame(count($result->candidates), $copy->searchIterations);
        $this->assertTrue($copy->capacityEvaluation === $result->capacityEvaluation);
        $this->assertTrue($copy->nextCentEvaluation === $result->nextCentEvaluation);
    }

    public function testCapStatesRejectDetachedOrMissingEvidence(): void
    {
        $policy = $this->capacity()->largestPrincipal(100, 0.0, 12, 100);
        $this->assertSame('policy_capped', $this->copy($policy)->state);
        $this->assertThrows(
            fn (): mixed => $this->copy($policy, ['capacityEvaluation' => null]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($policy, ['candidates' => []]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($policy, [
                'candidates' => array_slice($policy->candidates, 1),
            ]),
            \InvalidArgumentException::class
        );

        $envelope = $this->capacity()->largestPrincipal(MonetaryMath::MAX_CENTS, 0.0, 1);
        $this->assertSame('envelope_capped', $envelope->state);
        $this->assertSame(MonetaryMath::MAX_CENTS, $envelope->maximumPrincipalCents);
        $this->assertThrows(
            fn (): mixed => $this->copy($envelope, ['state' => 'optimal']),
            \InvalidArgumentException::class
        );
    }

    public function testOptimalReplayRejectsReorderedMissingAndExtraCandidates(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => array_reverse($result->candidates),
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => array_slice($result->candidates, 0, -1),
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => [...$result->candidates, $result->candidates[array_key_last($result->candidates)]],
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testReplayDerivesSearchMetadataInsteadOfTrustingLabels(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'searchIterations' => $result->searchIterations - 1,
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['evaluatedThroughMonth' => 1]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['nextCentEvaluation' => null]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['assumptionRequired' => true]),
            \InvalidArgumentException::class
        );
    }

    public function testBestAndNextEvaluationsMustBeIdenticalLogObjects(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);
        $capacityClone = clone $result->capacityEvaluation;
        $nextClone = clone $result->nextCentEvaluation;

        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['capacityEvaluation' => $capacityClone]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['nextCentEvaluation' => $nextClone]),
            \InvalidArgumentException::class
        );
    }

    public function testCandidateScenarioAndUpperBoundMustMatchExactly(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['annualNominalRate' => 0.01]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['paymentCents' => 3333334]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['termMonths' => 4]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['upperBoundCents' => 10000000]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['engineVersion' => '0.0.0']),
            \InvalidArgumentException::class
        );
    }

    public function testFixationLimitedRetainsMinimumAndUpperProbes(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 1000, 6);

        $this->assertSame('fixation_limited', $result->state);
        $this->assertCount(2, $result->candidates);
        $this->assertSame(1, $result->candidates[0]->principalCents);
        $this->assertSame('repaid', $result->candidates[0]->evaluation->state);
        $this->assertSame(1000, $result->candidates[1]->principalCents);
        $this->assertSame('fixation_limited', $result->candidates[1]->evaluation->state);
        $this->assertNull($result->capacityEvaluation);
        $this->assertNull($result->nextCentEvaluation);
        $this->assertSame('fixation_limited', $this->copy($result)->state);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => [$result->candidates[0]],
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => [$result->candidates[1]],
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'capacityEvaluation' => $result->candidates[0]->evaluation,
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testFixationUpperBoundOneReusesTheMinimumEvaluation(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 1, 6);

        $this->assertSame('policy_capped', $result->state);
        $this->assertSame(1, $result->maximumPrincipalCents);
        $this->assertSame(1, $result->searchIterations);
        $this->assertCount(1, $result->candidates);
        $this->assertTrue($result->capacityEvaluation === $result->candidates[0]->evaluation);
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => [$result->candidates[0], $result->candidates[0]],
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testFullTermInfeasibilityRetainsTheDuplicateOneCentEvaluation(): void
    {
        $result = $this->capacity()->largestPrincipal(1, 6.0, 1);

        $this->assertSame('infeasible', $result->state);
        $this->assertCount(2, $result->candidates);
        $this->assertSame(1, $result->candidates[0]->principalCents);
        $this->assertSame(1, $result->candidates[1]->principalCents);
        $this->assertSame('infeasible', $result->candidates[0]->evaluation->state);
        $this->assertSame('infeasible', $result->candidates[1]->evaluation->state);
        $this->assertTrue($result->nextCentEvaluation === $result->candidates[1]->evaluation);
        $this->assertSame(1, $result->nextCentEvaluation?->failure?->month);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'candidates' => [$result->candidates[0]],
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->copy($result, [
                'nextCentEvaluation' => $result->candidates[0]->evaluation,
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testIdenticalDeterministicStepsMayReuseImmutableEvidence(): void
    {
        $result = $this->capacity()->largestPrincipal(1, 6.0, 1);
        $first = $result->candidates[0];

        $copy = $this->copy($result, [
            'candidates' => [$first, $first],
            'nextCentEvaluation' => $first->evaluation,
        ]);

        $this->assertSame(2, $copy->searchIterations);
        $this->assertSame(2, count($copy->candidates));
        $this->assertTrue($copy->nextCentEvaluation === $first->evaluation);
    }

    public function testFullTermSearchPassesOriginalFixationThroughEveryCandidate(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, null, 24);

        $this->assertSame(24, $result->fixationMonths);
        $this->assertSame('optimal', $result->state);
        foreach ($result->candidates as $candidate) {
            $this->assertSame(24, $candidate->evaluation->fixationMonths);
        }
        $this->assertSame(24, $this->copy($result)->fixationMonths);
        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['fixationMonths' => null]),
            \InvalidArgumentException::class
        );
    }

    public function testCandidateCountBoundIsEnforcedBeforeReplay(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 100);
        $tooMany = array_fill(0, MortgageEvidenceLimits::MAX_CANDIDATES + 1, $result->candidates[0]);

        $this->assertThrows(
            fn (): mixed => $this->copy($result, ['candidates' => $tooMany]),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides */
    private function copy(MortgageCapacityResult $result, array $overrides = []): MortgageCapacityResult
    {
        return new MortgageCapacityResult(...array_merge([
            'state' => $result->state,
            'maximumPrincipalCents' => $result->maximumPrincipalCents,
            'upperBoundCents' => $result->upperBoundCents,
            'nextCentPrincipalCents' => $result->nextCentPrincipalCents,
            'capacityEvaluation' => $result->capacityEvaluation,
            'nextCentEvaluation' => $result->nextCentEvaluation,
            'searchIterations' => $result->searchIterations,
            'evaluatedThroughMonth' => $result->evaluatedThroughMonth,
            'assumptionRequired' => $result->assumptionRequired,
            'engineVersion' => $result->engineVersion,
            'annualNominalRate' => $result->annualNominalRate,
            'paymentCents' => $result->paymentCents,
            'termMonths' => $result->termMonths,
            'fixationMonths' => $result->fixationMonths,
            'policyCapCents' => $result->policyCapCents,
            'candidates' => $result->candidates,
        ], $overrides));
    }

    private function capacity(): MortgageCapacity
    {
        return new MortgageCapacity(new AmortizationScheduleGenerator());
    }
}
