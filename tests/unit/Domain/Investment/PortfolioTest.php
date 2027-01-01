<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Investment;

use OpenWealth\Domain\Investment\Portfolio;
use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Tests\Framework\TestCase;

final class PortfolioTest extends TestCase
{
    public function testCanonicalRoundTripPreservesEffectiveReturnFeesTaxesAndFlows(): void
    {
        $data = self::validData([
            'existingBalanceCents' => ['value' => 123456, 'provenance' => 'estimated'],
            'annualReturn' => ['value' => 0.05, 'provenance' => 'estimated'],
            'returnBasis' => ['value' => 'effective', 'provenance' => 'confirmed'],
            'annualFeeRate' => ['value' => 0.01, 'provenance' => 'estimated'],
            'taxTreatment' => ['value' => 'post_tax', 'provenance' => 'estimated'],
            'taxRate' => ['value' => 0.25, 'provenance' => 'estimated'],
            'defaultContributionGrowth' => ['value' => 0.02, 'provenance' => 'estimated'],
            'surplusReinvestment' => ['value' => 'enabled', 'provenance' => 'confirmed'],
            'withdrawals' => [self::withdrawalData('withdrawal-1', 10000)],
        ]);

        $portfolio = Portfolio::fromArray($data);

        $this->assertSame($data, $portfolio->toArray());
        $this->assertSame(123456, $portfolio->existingBalanceCents->requireKnownCents());
        $this->assertSame(0.05, $portfolio->annualReturn->requireKnown());
        $this->assertSame(0.25, $portfolio->taxRate->requireKnown());
        $this->assertTrue($portfolio->hasDirectEffectiveAnnualAssumption());
    }

    public function testNominalOrUnknownReturnNeverQualifiesForDirectEffectiveProjection(): void
    {
        $nominal = Portfolio::fromArray(self::validData([
            'returnBasis' => ['value' => 'nominal', 'provenance' => 'confirmed'],
        ]));
        $unknown = Portfolio::fromArray(self::validData([
            'annualReturn' => ['value' => null, 'provenance' => 'unknown'],
            'returnBasis' => ['value' => null, 'provenance' => 'unknown'],
            'taxTreatment' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertFalse($nominal->hasDirectEffectiveAnnualAssumption());
        $this->assertSame('nominal', $nominal->returnBasis->requireKnown());
        $this->assertFalse($unknown->hasDirectEffectiveAnnualAssumption());
        $this->assertNull($unknown->annualReturn->value);
        $this->assertNull($unknown->returnBasis->value);
        $this->assertNull($unknown->taxTreatment->value);
        $this->assertSame('unknown', $unknown->taxTreatment->provenance->value);
    }

    public function testNegativePerformanceIsRepresentableButEffectiveTotalLossIsInvalid(): void
    {
        $negative = Portfolio::fromArray(self::validData([
            'annualReturn' => ['value' => -0.05, 'provenance' => 'estimated'],
            'returnBasis' => ['value' => 'effective', 'provenance' => 'confirmed'],
        ]));
        $nominalTotalLoss = Portfolio::fromArray(self::validData([
            'annualReturn' => ['value' => -1.0, 'provenance' => 'estimated'],
            'returnBasis' => ['value' => 'nominal', 'provenance' => 'confirmed'],
        ]));

        $this->assertSame(-0.05, $negative->annualReturn->requireKnown());
        $this->assertTrue($negative->hasDirectEffectiveAnnualAssumption());
        $this->assertSame(-1.0, $nominalTotalLoss->annualReturn->requireKnown());
        $this->assertFalse($nominalTotalLoss->hasDirectEffectiveAnnualAssumption());
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'annualReturn' => ['value' => -1.0, 'provenance' => 'estimated'],
                'returnBasis' => ['value' => 'effective', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testZeroBalanceAndEmptyFlowsDifferFromAnExplicitZeroContribution(): void
    {
        $empty = Portfolio::fromArray(self::validData([
            'existingBalanceCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'contributions' => [],
            'withdrawals' => [],
        ]));
        $explicitZero = Portfolio::fromArray(self::validData([
            'existingBalanceCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'contributions' => [self::contributionData('contribution-zero', 0)],
        ]));

        $this->assertSame(0, $empty->existingBalanceCents->requireKnownCents());
        $this->assertCount(0, $empty->contributions);
        $this->assertCount(0, $empty->withdrawals);
        $this->assertCount(1, $explicitZero->contributions);
        $this->assertSame(0, $explicitZero->contributions[0]->monthlyAmountCents->requireKnownCents());
    }

    public function testTwoPortfoliosRoundTripIndependentlyWithDifferentPausesAndWithdrawals(): void
    {
        $data = [
            self::validData([
                'id' => 'portfolio-1',
                'existingBalanceCents' => ['value' => 0, 'provenance' => 'confirmed'],
                'contributions' => [self::contributionData('contribution-1', 0, '2027-06-01', '2027-08-31')],
                'withdrawals' => [],
            ]),
            self::validData([
                'id' => 'portfolio-2',
                'existingBalanceCents' => ['value' => 123456, 'provenance' => 'estimated'],
                'annualReturn' => ['value' => -0.05, 'provenance' => 'estimated'],
                'contributions' => [self::contributionData('contribution-2', 75000)],
                'withdrawals' => [self::withdrawalData('withdrawal-2', 10000, 'monthly', '2028-12-31')],
            ]),
        ];

        $portfolios = CanonicalCodec::objects($data, Portfolio::class);
        $roundTrip = array_map(static fn (Portfolio $portfolio): array => $portfolio->toArray(), $portfolios);

        $this->assertSame($data, $roundTrip);
        $this->assertSame('portfolio-1', $portfolios[0]->id);
        $this->assertSame('2027-06-01', $portfolios[0]->contributions[0]->pauseStartDate->requireKnown());
        $this->assertSame('portfolio-2', $portfolios[1]->id);
        $this->assertSame(123456, $portfolios[1]->existingBalanceCents->requireKnownCents());
        $this->assertSame(10000, $portfolios[1]->withdrawals[0]->amountCents->requireKnownCents());
    }

    public function testPortfolioRejectsInvalidMoneyRatesTreatmentsAndDuplicateFlows(): void
    {
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'existingBalanceCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'annualFeeRate' => ['value' => -0.01, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'taxRate' => ['value' => 1.01, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'surplusReinvestment' => ['value' => 'automatic_without_review', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData([
                'contributions' => [self::contributionData('duplicate'), self::contributionData('duplicate')],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalPortfolioRejectsMissingUnknownKeysAndNonListFlows(): void
    {
        $missing = self::validData();
        unset($missing['annualReturn']);
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
        $nonList = self::validData();
        $nonList['withdrawals']['withdrawal-1'] = self::withdrawalData('withdrawal-1');
        $this->assertThrows(
            static fn (): Portfolio => Portfolio::fromArray($nonList),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'portfolio-1',
            'existingBalanceCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'annualReturn' => ['value' => 0.05, 'provenance' => 'estimated'],
            'returnBasis' => ['value' => 'effective', 'provenance' => 'confirmed'],
            'annualFeeRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'taxTreatment' => ['value' => 'pre_tax', 'provenance' => 'estimated'],
            'taxRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'defaultContributionGrowth' => ['value' => 0.0, 'provenance' => 'estimated'],
            'surplusReinvestment' => ['value' => 'disabled', 'provenance' => 'confirmed'],
            'contributions' => [self::contributionData('contribution-1')],
            'withdrawals' => [],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private static function contributionData(
        string $id,
        int $amount = 50000,
        ?string $pauseStart = null,
        ?string $pauseEnd = null
    ): array {
        return [
            'id' => $id,
            'monthlyAmountCents' => ['value' => $amount, 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'annualGrowthRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'pauseStartDate' => ['value' => $pauseStart, 'provenance' => $pauseStart === null ? 'not_applicable' : 'estimated'],
            'pauseEndDate' => ['value' => $pauseEnd, 'provenance' => $pauseEnd === null ? 'not_applicable' : 'estimated'],
        ];
    }

    /** @return array<string, mixed> */
    private static function withdrawalData(
        string $id,
        int $amount = 10000,
        string $recurrence = 'once',
        ?string $endDate = null
    ): array {
        return [
            'id' => $id,
            'amountCents' => ['value' => $amount, 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'recurrence' => ['value' => $recurrence, 'provenance' => 'estimated'],
            'endDate' => ['value' => $endDate, 'provenance' => $endDate === null ? 'not_applicable' : 'estimated'],
        ];
    }
}
