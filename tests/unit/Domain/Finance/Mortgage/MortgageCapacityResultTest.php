<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Finance\Mortgage\MortgageCapacityResult;
use OpenWealth\Domain\Finance\Mortgage\MortgageResidualResult;
use OpenWealth\Tests\Framework\TestCase;

final class MortgageCapacityResultTest extends TestCase
{
    public function testCapStatesRequireARepaidProvenMaximum(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->makeResult([
                'state' => 'policy_capped',
                'maximumPrincipalCents' => 100,
                'upperBoundCents' => 100,
                'nextCentPrincipalCents' => null,
                'capacityEvaluation' => null,
                'nextCentEvaluation' => null,
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->makeResult([
                'state' => 'envelope_capped',
                'maximumPrincipalCents' => MonetaryMath::MAX_CENTS - 1,
                'upperBoundCents' => MonetaryMath::MAX_CENTS,
                'nextCentPrincipalCents' => null,
                'nextCentEvaluation' => null,
            ]),
            \InvalidArgumentException::class
        );

        $policy = $this->makeResult([
            'state' => 'policy_capped',
            'maximumPrincipalCents' => 100,
            'upperBoundCents' => 100,
            'nextCentPrincipalCents' => null,
            'nextCentEvaluation' => null,
        ]);
        $envelope = $this->makeResult([
            'state' => 'envelope_capped',
            'maximumPrincipalCents' => MonetaryMath::MAX_CENTS,
            'upperBoundCents' => MonetaryMath::MAX_CENTS,
            'nextCentPrincipalCents' => null,
            'nextCentEvaluation' => null,
        ]);
        $this->assertSame('policy_capped', $policy->state);
        $this->assertSame('envelope_capped', $envelope->state);
    }

    public function testOptimalRequiresAnActualFailedNextCentEvaluation(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->makeResult(['nextCentEvaluation' => null]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->makeResult([
                'nextCentEvaluation' => $this->residual('repaid'),
            ]),
            \InvalidArgumentException::class
        );

        $result = $this->makeResult();
        $this->assertSame('optimal', $result->state);
        $this->assertSame(101, $result->nextCentPrincipalCents);
        $this->assertSame('beyond_horizon', $result->nextCentEvaluation?->state);
    }

    public function testFixationLimitedRequiresProbeMetadataAndNoCapacityClaim(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->makeResult([
                'state' => 'fixation_limited',
                'maximumPrincipalCents' => null,
                'upperBoundCents' => null,
                'nextCentPrincipalCents' => null,
                'capacityEvaluation' => null,
                'nextCentEvaluation' => null,
                'searchIterations' => 0,
                'evaluatedThroughMonth' => 6,
                'assumptionRequired' => true,
            ]),
            \InvalidArgumentException::class
        );

        $result = $this->makeResult([
            'state' => 'fixation_limited',
            'maximumPrincipalCents' => null,
            'upperBoundCents' => 1200,
            'nextCentPrincipalCents' => null,
            'capacityEvaluation' => null,
            'nextCentEvaluation' => null,
            'searchIterations' => 1,
            'evaluatedThroughMonth' => 1,
            'assumptionRequired' => true,
        ]);
        $this->assertSame('fixation_limited', $result->state);
        $this->assertSame(1, $result->searchIterations);
        $this->assertTrue($result->assumptionRequired);
    }

    public function testInfeasibleRequiresFailedOneCentEvidence(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->makeResult([
                'state' => 'infeasible',
                'maximumPrincipalCents' => null,
                'upperBoundCents' => 1200,
                'nextCentPrincipalCents' => 1,
                'capacityEvaluation' => null,
                'nextCentEvaluation' => null,
                'searchIterations' => 1,
                'evaluatedThroughMonth' => null,
            ]),
            \InvalidArgumentException::class
        );

        $result = $this->makeResult([
            'state' => 'infeasible',
            'maximumPrincipalCents' => null,
            'upperBoundCents' => 1200,
            'nextCentPrincipalCents' => 1,
            'capacityEvaluation' => null,
            'nextCentEvaluation' => $this->residual('infeasible'),
            'searchIterations' => 1,
            'evaluatedThroughMonth' => null,
        ]);
        $this->assertSame('infeasible', $result->state);
        $this->assertSame('infeasible', $result->nextCentEvaluation?->state);
        $this->assertNull($result->evaluatedThroughMonth);
    }

    /** @param array<string, mixed> $overrides */
    private function makeResult(array $overrides = []): MortgageCapacityResult
    {
        return new MortgageCapacityResult(...array_merge([
            'state' => 'optimal',
            'maximumPrincipalCents' => 100,
            'upperBoundCents' => 1000,
            'nextCentPrincipalCents' => 101,
            'capacityEvaluation' => $this->residual('repaid'),
            'nextCentEvaluation' => $this->residual('beyond_horizon'),
            'searchIterations' => 2,
            'evaluatedThroughMonth' => 12,
            'assumptionRequired' => false,
            'engineVersion' => '0.3.1',
        ], $overrides));
    }

    private function residual(string $state): MortgageResidualResult
    {
        $repaid = $state === 'repaid';
        $infeasible = $state === 'infeasible';
        return new MortgageResidualResult(
            state: $state,
            residualCents: $repaid ? 0 : ($infeasible ? null : 1),
            payoffMonth: $repaid ? 1 : null,
            finalPaymentCents: $repaid ? 100 : null,
            requestedMonth: 12,
            evaluatedThroughMonth: $infeasible ? null : 1,
            assumptionRequired: $state === 'fixation_limited',
            entries: [],
            engineVersion: '0.3.1',
        );
    }
}
