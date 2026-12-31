<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Fixtures;

use OpenWealth\Domain\Finance\Inflation\InflationAdjuster;
use OpenWealth\Domain\Finance\Investment\InvestmentProjector;
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\AnnuityCalculator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Tests\Framework\TestCase;

final class ReferenceFixtureTest extends TestCase
{
    public function testEngineMatchesSharedReferenceFixtures(): void
    {
        $fixtures = require dirname(__DIR__, 2) . '/fixtures/reference_values.php';

        $a = $fixtures['fixture_A'];
        $calculator = new AnnuityCalculator();
        $this->assertIntNear($a['monthlyPaymentCents'], $calculator->monthlyPaymentCents($a['principalCents'], $a['annualNominalRate'], $a['payments']), 1);

        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generate($a['principalCents'], $a['annualNominalRate'], $a['payments']);
        $this->assertCount($a['payments'], $entries);
        $this->assertSame($a['month1']['interestCents'], $entries[0]->interestCents);
        $this->assertIntNear($a['finalMonth']['paymentCents'], $entries[335]->paymentCents, 2);
        $this->assertSame(0, $entries[335]->remainingBalanceCents);
        $sumPrincipal = array_sum(array_map(static fn($e) => $e->principalCents, $entries));
        $this->assertSame($a['principalCents'], $sumPrincipal);

        $residual = $fixtures['residual_after_12_months'];
        $partial = $generator->generateWithPayment($residual['principalCents'], $residual['annualNominalRate'], $residual['paymentCents'], $residual['months']);
        $this->assertIntNear($residual['residualCents'], $partial[11]->remainingBalanceCents, 12);

        $inv = $fixtures['investment_5pct'];
        $projector = new InvestmentProjector();
        $balances = $projector->projectMonthly($inv['initialCents'], $inv['monthlyContributionCents'], $inv['annualReturn'], $inv['months']);
        $this->assertIntNear($inv['month1BalanceCents'], $balances[0], 1);
        $this->assertIntNear($inv['month12BalanceCents'], $balances[11], 2);

        $c = $fixtures['fixture_C'];
        $adjuster = new InflationAdjuster();
        $this->assertSame($c['realReturn'], $adjuster->realReturn($c['nominalReturn'], $c['inflation']));
        $rv = $fixtures['inflation_real_value'];
        $this->assertIntNear($rv['realValueCents'], $adjuster->realValueCents($rv['nominalCents'], $rv['annualInflation'], $rv['years']), 1);

        $b = $fixtures['fixture_B'];
        $acquisition = new AcquisitionCostCalculator();
        $result = $acquisition->priceFromTotalBudget($b['totalBudgetCents'], $b['costRate']);
        $this->assertSame($b['priceCents'], $result['priceCents']);
        $this->assertSame($b['costsCents'], $result['costsCents']);
        $this->assertSame($b['roundTripBudgetCents'], $acquisition->totalBudgetFromPrice($b['priceCents'], $b['costRate']));
    }
}
