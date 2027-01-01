<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\Mortgage\AmortizationEntry;
use OpenWealth\Domain\Finance\Mortgage\MortgageEvidenceLimits;
use OpenWealth\Domain\Finance\Mortgage\MortgageFailureEvidence;
use OpenWealth\Domain\Finance\Mortgage\MortgageResidualResult;
use OpenWealth\Tests\Framework\TestCase;

final class MortgageResidualResultTest extends TestCase
{
    public function testManualRepaidEvidenceIsAcceptedWithoutATrustedFactory(): void
    {
        $result = $this->repaid();

        $this->assertSame('repaid', $result->state);
        $this->assertSame(2, $result->payoffMonth);
        $this->assertSame(40000, $result->finalPaymentCents);
        $this->assertSame(100000, $result->principalCents);
    }

    public function testEmptyRepaidEvidenceIsRejected(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->repaid(['entries' => []]),
            \InvalidArgumentException::class
        );
    }

    public function testTruncatedBeyondHorizonEvidenceIsRejected(): void
    {
        $entries = $this->repaidEntries();
        $this->assertThrows(
            fn (): mixed => $this->repaid([
                'state' => 'beyond_horizon',
                'residualCents' => 40000,
                'payoffMonth' => null,
                'finalPaymentCents' => null,
                'evaluatedThroughMonth' => 1,
                'entries' => [$entries[0]],
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testTruncatedRepaidEvidenceCannotReclassifyARegularEntryAsFinal(): void
    {
        $entries = $this->repaidEntries();
        $this->assertThrows(
            fn (): mixed => $this->repaid([
                'payoffMonth' => 1,
                'finalPaymentCents' => 60000,
                'evaluatedThroughMonth' => 1,
                'entries' => [$entries[0]],
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testWrongCanonicalInterestIsRejectedEvenWhenLocalIdentitiesBalance(): void
    {
        $valid = $this->beyond();
        $this->assertSame(99000, $valid->residualCents);

        $forged = new AmortizationEntry(1, 2000, 1001, 999, 99001);
        $this->assertThrows(
            fn (): mixed => $this->beyond(['entries' => [$forged]]),
            \InvalidArgumentException::class
        );
    }

    public function testNonSequentialEntriesAreRejected(): void
    {
        $entries = $this->repaidEntries();
        $entries[1] = new AmortizationEntry(3, 40000, 0, 40000, 0);

        $this->assertThrows(
            fn (): mixed => $this->repaid(['entries' => $entries]),
            \InvalidArgumentException::class
        );
    }

    public function testExactSupportedEngineVersionIsRequired(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->repaid(['engineVersion' => '0.0.0']),
            \InvalidArgumentException::class
        );
    }

    public function testMonthOneInfeasibilityAcceptsEmptyEntriesOnlyWithFailureProof(): void
    {
        $result = $this->infeasible();

        $this->assertSame('infeasible', $result->state);
        $this->assertCount(0, $result->entries);
        $this->assertSame(1, $result->failure?->month);
        $this->assertNull($result->evaluatedThroughMonth);

        $this->assertThrows(
            fn (): mixed => $this->infeasible(['failure' => null]),
            \InvalidArgumentException::class
        );
    }

    public function testInfeasibilityRejectsWrongInterestOpeningBalanceAndGuard(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->infeasible([
                'failure' => new MortgageFailureEvidence(1, 10000000, 99999),
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->infeasible([
                'failure' => new MortgageFailureEvidence(1, 9999999, 100000),
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->infeasible(['paymentCents' => 100001]),
            \InvalidArgumentException::class
        );
    }

    public function testFixationLimitedEvidenceMustCoverTheWholeFixation(): void
    {
        $valid = $this->fixationLimited();
        $this->assertSame(400, $valid->residualCents);
        $this->assertSame(6, $valid->evaluatedThroughMonth);

        $entries = $this->fixationEntries();
        $this->assertThrows(
            fn (): mixed => $this->fixationLimited([
                'residualCents' => 500,
                'evaluatedThroughMonth' => 5,
                'entries' => array_slice($entries, 0, 5),
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->fixationLimited([
                'state' => 'beyond_horizon',
                'assumptionRequired' => false,
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testFixationEqualToRequestedMonthRemainsBeyondHorizon(): void
    {
        $result = $this->fixationLimited([
            'state' => 'beyond_horizon',
            'requestedMonth' => 6,
            'fixationMonths' => 6,
            'assumptionRequired' => false,
        ]);

        $this->assertSame('beyond_horizon', $result->state);
        $this->assertFalse($result->assumptionRequired);
    }

    public function testLongOriginalFixationDoesNotInflateTheEffectiveWorkHorizon(): void
    {
        $result = $this->repaid(['fixationMonths' => PHP_INT_MAX]);

        $this->assertSame(PHP_INT_MAX, $result->fixationMonths);
        $this->assertSame(12, $result->requestedMonth);
        $this->assertCount(2, $result->entries);
    }

    public function testAbsoluteHorizonAndEntryBoundsAreEnforced(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->repaid([
                'requestedMonth' => MortgageEvidenceLimits::MAX_TERM_MONTHS + 1,
            ]),
            \InvalidArgumentException::class
        );

        $entries = array_fill(
            0,
            MortgageEvidenceLimits::MAX_TERM_MONTHS + 1,
            $this->repaidEntries()[0]
        );
        $this->assertThrows(
            fn (): mixed => $this->repaid([
                'requestedMonth' => MortgageEvidenceLimits::MAX_TERM_MONTHS,
                'entries' => $entries,
            ]),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides */
    private function repaid(array $overrides = []): MortgageResidualResult
    {
        return new MortgageResidualResult(...array_merge([
            'state' => 'repaid',
            'residualCents' => 0,
            'payoffMonth' => 2,
            'finalPaymentCents' => 40000,
            'requestedMonth' => 12,
            'evaluatedThroughMonth' => 2,
            'assumptionRequired' => false,
            'entries' => $this->repaidEntries(),
            'engineVersion' => EngineVersion::VERSION,
            'principalCents' => 100000,
            'annualNominalRate' => 0.0,
            'paymentCents' => 60000,
            'fixationMonths' => null,
            'failure' => null,
        ], $overrides));
    }

    /** @return list<AmortizationEntry> */
    private function repaidEntries(): array
    {
        return [
            new AmortizationEntry(1, 60000, 0, 60000, 40000),
            new AmortizationEntry(2, 40000, 0, 40000, 0),
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function beyond(array $overrides = []): MortgageResidualResult
    {
        return new MortgageResidualResult(...array_merge([
            'state' => 'beyond_horizon',
            'residualCents' => 99000,
            'payoffMonth' => null,
            'finalPaymentCents' => null,
            'requestedMonth' => 1,
            'evaluatedThroughMonth' => 1,
            'assumptionRequired' => false,
            'entries' => [new AmortizationEntry(1, 2000, 1000, 1000, 99000)],
            'engineVersion' => EngineVersion::VERSION,
            'principalCents' => 100000,
            'annualNominalRate' => 0.12,
            'paymentCents' => 2000,
            'fixationMonths' => null,
            'failure' => null,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function infeasible(array $overrides = []): MortgageResidualResult
    {
        return new MortgageResidualResult(...array_merge([
            'state' => 'infeasible',
            'residualCents' => null,
            'payoffMonth' => null,
            'finalPaymentCents' => null,
            'requestedMonth' => 12,
            'evaluatedThroughMonth' => null,
            'assumptionRequired' => false,
            'entries' => [],
            'engineVersion' => EngineVersion::VERSION,
            'principalCents' => 10000000,
            'annualNominalRate' => 0.12,
            'paymentCents' => 50000,
            'fixationMonths' => null,
            'failure' => new MortgageFailureEvidence(1, 10000000, 100000),
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function fixationLimited(array $overrides = []): MortgageResidualResult
    {
        return new MortgageResidualResult(...array_merge([
            'state' => 'fixation_limited',
            'residualCents' => 400,
            'payoffMonth' => null,
            'finalPaymentCents' => null,
            'requestedMonth' => 12,
            'evaluatedThroughMonth' => 6,
            'assumptionRequired' => true,
            'entries' => $this->fixationEntries(),
            'engineVersion' => EngineVersion::VERSION,
            'principalCents' => 1000,
            'annualNominalRate' => 0.0,
            'paymentCents' => 100,
            'fixationMonths' => 6,
            'failure' => null,
        ], $overrides));
    }

    /** @return list<AmortizationEntry> */
    private function fixationEntries(): array
    {
        $entries = [];
        for ($month = 1; $month <= 6; $month++) {
            $entries[] = new AmortizationEntry($month, 100, 0, 100, 1000 - $month * 100);
        }
        return $entries;
    }
}
