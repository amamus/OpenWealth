"""Cross-check PHP postings against discounted cash flows using decimal arithmetic."""
from decimal import Decimal, ROUND_HALF_UP, localcontext
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
PHP = r'''
require "src/autoload.php";
use OpenWealth\Domain\Finance\Mortgage\AnnuityCalculator;
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
$args = [(int)$argv[1], (float)$argv[2], (int)$argv[3]];
echo json_encode([(new AnnuityCalculator)->monthlyPaymentCents(...$args),
                  (new AmortizationScheduleGenerator)->generate(...$args)], JSON_THROW_ON_ERROR);
'''


def cents(value):
    return int(value.to_integral_value(rounding=ROUND_HALF_UP))


def verify(principal, annual, months):
    rate = Decimal(annual) / 12
    discounts = sum((1 + rate) ** -month for month in range(1, months + 1))
    payment = cents(principal / discounts)
    quote, rows = json.loads(subprocess.check_output(
        ['php', '-r', PHP, str(principal), annual, str(months)], cwd=ROOT))
    if (quote, len(rows)) != (payment, months):
        raise ValueError((annual, quote, payment, len(rows)))
    balance = principal
    for month, row in enumerate(rows, 1):
        interest = cents(balance * rate)
        paid = payment if month < months else balance + interest
        balance -= paid - interest
        expected = dict(month=month, paymentCents=paid, interestCents=interest,
                        principalCents=paid - interest, remainingBalanceCents=balance)
        if row != expected:
            raise ValueError((annual, row, expected))
    print(annual, months, payment, paid, balance)


with localcontext() as context:
    context.prec = 80
    for nominal in ('0.048', '1e-12', '1e-14', '1e-16'):
        verify(90_000_000, nominal, 336)
    for amount in (10_000_049, 10_000_050, 10_000_051):
        verify(amount, '0.04', 1)
    verify(225, '1e-16', 2)
    verify(1_000_015, '1e-16', 10)
