<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Infrastructure\Input;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;

final class JsonSnapshotCodecTest extends TestCase
{
    public function testCanonicalJsonRoundTripPreservesFloatTypesAndDomainSnapshot(): void
    {
        $codec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();

        $json = $codec->encode($data);

        foreach ([
            '"expectedRentalGrowth":{"value":0.0',
            '"recognitionFactor":{"value":1.0',
            '"landAreaSquareMetres":{"value":500.0',
            '"annualFeeRate":{"value":0.0',
            '"annualNominalRate":{"value":0.079',
            '"livingAreaSquareMetres":{"value":140.5',
        ] as $fragment) {
            $this->assertTrue(str_contains($json, $fragment), 'Missing canonical JSON fragment ' . $fragment);
        }

        $decoded = $codec->decode($json);
        $this->assertSame($data, $decoded);
        $this->assertSame($data, InputSnapshot::fromArray($decoded)->toArray());
        $validation = $this->validator()->validate($decoded);
        $this->assertTrue($validation->isValid());
        $this->assertTrue($validation->isComplete());
        $this->assertSame([], $validation->issues());
        $this->assertSame($json, $codec->encode($decoded));
    }

    public function testJsonIntegerTokensNormalizeOnlySchemaFloatFields(): void
    {
        $codec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $json = $codec->encode($data);
        $cases = [
            ['"recognitionFactor":{"value":1.0', '"recognitionFactor":{"value":1', 2],
            ['"expectedRentalGrowth":{"value":0.0', '"expectedRentalGrowth":{"value":0', 1],
            ['"annualFeeRate":{"value":0.0', '"annualFeeRate":{"value":0', 2],
            ['"landAreaSquareMetres":{"value":500.0', '"landAreaSquareMetres":{"value":500', 2],
        ];
        foreach ($cases as [$search, $replace, $expectedReplacements]) {
            $replacements = 0;
            $json = str_replace($search, $replace, $json, $replacements);
            $this->assertSame($expectedReplacements, $replacements);
        }

        $decoded = $codec->decode($json);

        $this->assertSame($data, $decoded);
        $this->assertTrue(is_float($decoded['household']['incomeSources'][0]['recognitionFactor']['value']));
        $this->assertTrue(is_float($decoded['household']['housing']['expectedRentalGrowth']['value']));
        $this->assertTrue(is_float($decoded['properties'][0]['landAreaSquareMetres']['value']));
        $this->assertTrue(is_float($decoded['portfolios'][0]['annualFeeRate']['value']));
        $this->assertSame($data, InputSnapshot::fromArray($decoded)->toArray());
        $validation = $this->validator()->validate($decoded);
        $this->assertTrue($validation->isValid());
        $this->assertTrue($validation->isComplete());
    }

    public function testJsonFloatTokensDoNotRelaxIntegerOrMoneyFields(): void
    {
        $codec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $cases = [
            [
                '"memberCount":{"value":2',
                '"memberCount":{"value":2.0',
                'household.memberCount',
                'validation.household.member_count.invalid_type',
            ],
            [
                '"regularLivingExpensesCents":{"value":150000',
                '"regularLivingExpensesCents":{"value":150000.0',
                'household.regularLivingExpensesCents',
                'validation.household.regular_living_expenses_cents.invalid_type',
            ],
        ];

        foreach ($cases as [$search, $replace, $path, $code]) {
            $replacements = 0;
            $json = str_replace($search, $replace, $codec->encode($data), $replacements);
            $this->assertSame(1, $replacements);
            $decoded = $codec->decode($json);
            $validation = $this->validator()->validate($decoded);

            $this->assertSame([
                ['fieldPath' => $path, 'code' => $code, 'severity' => 'error'],
            ], $validation->issues());
            $this->assertThrows(
                static fn (): InputSnapshot => InputSnapshot::fromArray($decoded),
                \InvalidArgumentException::class
            );
        }
    }

    public function testJsonMonetaryEnvelopeUsesExactIntegerSemantics(): void
    {
        $codec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $maximum = $data;
        $maximum['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => MonetaryMath::MAX_CENTS,
            'provenance' => 'estimated',
        ];

        $decodedMaximum = $codec->decode($codec->encode($maximum));
        $this->assertSame($maximum, $decodedMaximum);
        $this->assertSame($maximum, InputSnapshot::fromArray($decodedMaximum)->toArray());
        $maximumValidation = $this->validator()->validate($decodedMaximum);
        $this->assertTrue($maximumValidation->isValid());
        $this->assertTrue($maximumValidation->isComplete());
        $this->assertSame([], $maximumValidation->issues());

        $cases = [
            [(string) (MonetaryMath::MAX_CENTS + 1), 'out_of_range', false],
            ['9223372036854775808', 'invalid_type', true],
        ];
        foreach ($cases as [$token, $reason, $expectsFloat]) {
            $replacements = 0;
            $json = str_replace(
                '"monthlyAmountCents":{"value":200000',
                '"monthlyAmountCents":{"value":' . $token,
                $codec->encode($data),
                $replacements
            );
            $this->assertSame(1, $replacements);
            $decoded = $codec->decode($json);
            $value = $decoded['household']['incomeSources'][0]['monthlyAmountCents']['value'];
            $this->assertSame($expectsFloat, is_float($value));
            if (!$expectsFloat) {
                $this->assertTrue(is_int($value));
            }

            $validation = $this->validator()->validate($decoded);
            $this->assertSame([
                [
                    'fieldPath' => 'household.incomeSources[0].monthlyAmountCents',
                    'code' => 'validation.household.income_sources.monthly_amount_cents.' . $reason,
                    'severity' => 'error',
                ],
            ], $validation->issues());
            $this->assertThrows(
                static fn (): InputSnapshot => InputSnapshot::fromArray($decoded),
                \InvalidArgumentException::class
            );
        }
    }

    public function testJsonBoundaryRejectsMalformedOversizedDeepAndNonObjectInput(): void
    {
        $codec = new JsonSnapshotCodec(maxDecodeBytes: 64, maxDepth: 8);

        $this->assertThrows(static fn (): mixed => new JsonSnapshotCodec(maxDecodeBytes: 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => new JsonSnapshotCodec(maxDepth: 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): array => $codec->decode('{'), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): array => $codec->decode(str_repeat(' ', 65)), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): array => $codec->decode('null'), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): array => $codec->decode('[]'), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): array => $codec->decode(
            '{"a":' . str_repeat('[', 9) . '0' . str_repeat(']', 9) . '}'
        ), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): string => $codec->encode([]), \InvalidArgumentException::class);
        $this->assertThrows(
            static fn (): string => $codec->encode(['bad' => "\xB1\xB1"]),
            \InvalidArgumentException::class
        );

        try {
            $codec->decode('{"privateMarker":}');
            $this->fail('Malformed JSON was accepted');
        } catch (\InvalidArgumentException $error) {
            $this->assertFalse(str_contains($error->getMessage(), 'privateMarker'));
        }
    }

    public function testNullByteDateIsAFieldIssueAndDomainTypeErrorWithoutPayloadDisclosure(): void
    {
        $codec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $data['effectiveDate']['value'] = "2027-01-01\0private-marker";

        $decoded = $codec->decode($codec->encode($data));
        $validation = $this->validator()->validate($decoded);

        $this->assertSame([
            [
                'fieldPath' => 'effectiveDate',
                'code' => 'validation.effective_date.invalid_date',
                'severity' => 'error',
            ],
        ], $validation->issues());
        $this->assertFalse(str_contains(
            json_encode($validation->issues(), JSON_THROW_ON_ERROR),
            'private-marker'
        ));
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray($decoded),
            \InvalidArgumentException::class
        );
    }

    private function validator(): InputSnapshotValidator
    {
        return new InputSnapshotValidator(
            new InputLimits(),
            new AcquisitionDerivation(new AcquisitionCostCalculator())
        );
    }
}
